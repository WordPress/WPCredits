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

	const NONCE = 'wpcpm_checker_run';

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
				__( 'Looks up everyone whose mentor application is selected on their WordPress.org profile. Anyone who has completed "%s" can be made a mentor on this site.', 'wpcredits-program-manager' ),
				$settings['course_title']
			);
		}

		return sprintf(
			/* translators: 1: source status, 2: course title, 3: target status. */
			__( 'Checks every mentor application selected on this site, and, until Stop checking mentors in Airtable is ticked, every mentor whose Airtable status is "%1$s", against their WordPress.org profile. An applicant who has completed "%2$s" is made a mentor on this site, and an Airtable mentor is moved to "%3$s".', 'wpcredits-program-manager' ),
			$settings['source_status'],
			$settings['course_title'],
			$settings['target_status']
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`): the checker then looks up
	 * the applications selected on this site and nobody else, and its words and settings are about them alone. False
	 * when the reader is not loaded.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The most recent run as the screen, the Tools card and Promote all eligible read it.
	 *
	 * Once the site keeps the record a stored run may still be one made before: its rows about Airtable's mentors
	 * offer a Promote that can only be refused, and its notes and its error are in Airtable's words. Those rows and
	 * that error are left out, and an application made a mentor then says so and no more. The stored run is not
	 * changed, and the next run replaces it.
	 *
	 * @return array As `WPCPM_Mentor_Checker_Runner::get_last_run()`.
	 */
	private static function shown_run() {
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
					: __( 'The application was not made a mentor.', 'wpcredits-program-manager' );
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
	 * applications selected on this site are checked without it.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return WPCPM_Settings::is_connected();
	}

	/**
	 * Always ready: the applications selected on this site are checked, and made mentors, without the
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

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpcpm_checker_flush_cache', array( $this, 'handle_flush_cache' ) );
		add_action( 'admin_post_wpcpm_checker_clear_results', array( $this, 'handle_clear_results' ) );

		add_action( 'wp_ajax_wpcpm_checker_start_run', array( $this, 'ajax_start_run' ) );
		add_action( 'wp_ajax_wpcpm_checker_process_batch', array( $this, 'ajax_process_batch' ) );
		add_action( 'wp_ajax_wpcpm_checker_promote', array( $this, 'ajax_promote' ) );
		add_action( 'wp_ajax_wpcpm_checker_promote_all', array( $this, 'ajax_promote_all' ) );
	}

	/**
	 * Deactivation: drop the daily schedule and a waiting retry of the Slack message.
	 */
	public function deactivate() {
		wp_clear_scheduled_hook( WPCPM_Mentor_Checker_Runner::CRON_HOOK );
		wp_clear_scheduled_hook( WPCPM_Mentor_Checker_Slack::RETRY_HOOK );
	}

	/**
	 * Uninstall: drop stored results, cached profile reads and what the Slack message keeps.
	 */
	public function uninstall() {
		WPCPM_Mentor_Checker_Runner::clear_last_run();
		WPCPM_Mentor_Checker_Profile::flush_cache();
		WPCPM_Mentor_Checker_Slack::forget();
		wp_clear_scheduled_hook( WPCPM_Mentor_Checker_Runner::CRON_HOOK );
	}

	/**
	 * A status line for the Tools screen and the Overview: what is not checked, while Airtable is not
	 * connected, and otherwise the last run. The tool is ready all the same (`is_ready()`), so both
	 * screens print the line as the words it is, not as a warning.
	 *
	 * @return string
	 */
	public function status_line() {
		// What is not checked comes before when it last ran: Airtable's mentors are not read without it. Nothing is
		// left unchecked once the site keeps the record, connection or none.
		if ( ! self::site_mode() && ! self::is_configured() ) {
			return __( 'Airtable is not connected: the applications selected on this site are checked, and Airtable\'s mentors are not.', 'wpcredits-program-manager' );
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
	 * The checker's settings, which its screen's Settings section draws and saves.
	 *
	 * @return string[]
	 */
	public function settings_keys() {
		return array(
			'checker_source_status',
			'checker_target_status',
			'checker_course_slug',
			'checker_course_title',
			'checker_completion_phrase',
			'checker_timeline_filter',
			'checker_max_pages',
			'checker_batch_size',
			'checker_request_delay',
			'checker_cache_ttl',
			'checker_cron_enabled',
			'checker_cron_promotes',
			'checker_skip_airtable',
			'checker_slack_webhook',
			'checker_slack_channel',
		);
	}

	/**
	 * The rows of the checker's Settings section, in the order a run asks its questions: whose
	 * status, to what, which course by which signal, how a profile's history is read, the daily
	 * check, and who is told on Slack.
	 *
	 * Once the site keeps the record a run reads and writes no status, so the three rows about
	 * Airtable's mentors are not drawn, and Airtable is not asked for their choices. A Save leaves a
	 * status it was not posted as it is, but reads a missing box as unticked, so Stop checking
	 * mentors in Airtable goes with the form in a hidden field while it is ticked.
	 */
	protected function render_settings_rows() {
		$settings = WPCPM_Settings::get();

		if ( self::site_mode() ) {
			if ( ! empty( $settings['checker_skip_airtable'] ) ) {
				echo '<input type="hidden" name="checker_skip_airtable" value="1" />';
			}
		} else {
			$this->render_status_rows( $settings );
		}

		$this->render_check_rows( $settings );
	}

	/**
	 * The three rows about the mentors in Airtable: the status a run looks up, the box that stops it, and the status a
	 * promotion writes.
	 *
	 * @param array $settings The settings stored.
	 */
	private function render_status_rows( array $settings ) {
		$statuses = WPCPM_Settings_Choices::mentor_statuses( $settings );
		$why      = WPCPM_Settings_Rows::typed( 'status', WPCPM_Settings_Choices::why_empty( 'mentor_statuses', $settings ) );

		WPCPM_Settings_Rows::select_row( 'checker_source_status', __( 'Check mentors with status', 'wpcredits-program-manager' ), $settings['checker_source_status'], $statuses, __( 'Only mentors holding this status are looked up.', 'wpcredits-program-manager' ), $why );

		// A stop and not a "keep reading" box: a save from a page that does not draw it posts no box,
		// which reads as unticked, and Airtable's mentors go on being checked (`WPCPM_Settings::save()`).
		$airtable = __( 'Mentors in Airtable', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="checker_skip_airtable" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $airtable ),
			checked( ! empty( $settings['checker_skip_airtable'] ), true, false ),
			esc_html__( 'Stop checking mentors in Airtable', 'wpcredits-program-manager' ),
			esc_html__( 'Tick it once no mentor in Airtable holds the status above: until then the mentors selected in Airtable before applications moved to this site are checked too.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $airtable );

		WPCPM_Settings_Rows::select_row( 'checker_target_status', __( 'Promote them to', 'wpcredits-program-manager' ), $settings['checker_target_status'], $statuses, __( 'Writing this status needs the <code>data.records:write</code> scope on the token.', 'wpcredits-program-manager' ), $why );
	}

	/**
	 * The rows about the check itself: the course and its signals, the profile's history, the daily check and Slack.
	 *
	 * @param array $settings The settings stored.
	 */
	private function render_check_rows( array $settings ) {
		// Typed, not chosen: learn.wordpress.org has no read API to list its courses from.
		WPCPM_Settings_Rows::text_row( 'checker_course_title', __( 'Course title', 'wpcredits-program-manager' ), $settings['checker_course_title'] );
		WPCPM_Settings_Rows::text_row( 'checker_course_slug', __( 'Course slug', 'wpcredits-program-manager' ), $settings['checker_course_slug'], __( 'The slug in the learn.wordpress.org course URL, and the reliable signal: the title is only a fallback.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::text_row( 'checker_completion_phrase', __( 'Completion phrase', 'wpcredits-program-manager' ), $settings['checker_completion_phrase'], __( 'Both this phrase and the course must appear in the same profile history entry, so someone who merely blogged about the course is not counted.', 'wpcredits-program-manager' ) );

		$filter = __( 'Profile history filter', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><label><input type="radio" name="checker_timeline_filter" value="meta"%2$s> %3$s</label><br><label><input type="radio" name="checker_timeline_filter" value="all"%4$s> %5$s</label></fieldset><p class="description">%6$s</p>',
			esc_html( $filter ),
			checked( $settings['checker_timeline_filter'], 'meta', false ),
			esc_html__( 'Milestones only (faster)', 'wpcredits-program-manager' ),
			checked( $settings['checker_timeline_filter'], 'all', false ),
			esc_html__( 'All contributions', 'wpcredits-program-manager' ),
			esc_html__( 'Course completions are always milestone entries, so the faster filter reads roughly 40% fewer pages.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $filter, __( 'Switch to all contributions only if WordPress.org changes and completions stop being found.', 'wpcredits-program-manager' ) );

		WPCPM_Settings_Rows::number_row( 'checker_max_pages', __( 'Maximum history pages per mentor', 'wpcredits-program-manager' ), $settings['checker_max_pages'], 1, 100, __( 'A mentor whose history is longer than this is reported as "could not check", never as "not completed", since a false negative would leave them waiting.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'checker_batch_size', __( 'Mentors per batch', 'wpcredits-program-manager' ), $settings['checker_batch_size'], 1, 25, __( 'Each mentor can cost several requests to WordPress.org, so smaller batches keep the screen responsive.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'checker_request_delay', __( 'Delay between requests (ms)', 'wpcredits-program-manager' ), $settings['checker_request_delay'], 0, 5000 );
		WPCPM_Settings_Rows::number_row( 'checker_cache_ttl', __( 'Cache profile results for (seconds)', 'wpcredits-program-manager' ), $settings['checker_cache_ttl'], 0, MONTH_IN_SECONDS, __( 'Only settled answers are cached and a failed read is always retried; set to 0 to disable.', 'wpcredits-program-manager' ) );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="checker_cron_enabled" value="1"%2$s> %3$s</label><br><label><input type="checkbox" name="checker_cron_promotes" value="1"%4$s> %5$s</label><p class="description">%6$s</p></td></tr>',
			esc_html__( 'Daily check', 'wpcredits-program-manager' ),
			checked( ! empty( $settings['checker_cron_enabled'] ), true, false ),
			esc_html__( 'Run the check automatically once a day', 'wpcredits-program-manager' ),
			checked( ! empty( $settings['checker_cron_promotes'] ), true, false ),
			esc_html__( 'Let the daily check also promote mentors', 'wpcredits-program-manager' ),
			self::site_mode()
				? esc_html__( 'Both are off by default. With the second one on, the daily check can make mentors on this site while nobody is watching, so turn it on deliberately.', 'wpcredits-program-manager' )
				: esc_html__( 'Both off by default: an unattended promotion writes to the shared Airtable base and can make mentors on this site, so turn the second one on deliberately.', 'wpcredits-program-manager' )
		);

		// The webhook is a secret like the Airtable token: shown masked, blank keeps it, "remove"
		// takes it away (`WPCPM_Settings::write()`).
		WPCPM_Settings_Rows::text_row(
			'checker_slack_webhook',
			__( 'Slack webhook', 'wpcredits-program-manager' ),
			WPCPM_Settings::masked_slack_webhook(),
			__( 'Where the message after each promotion goes: leave blank to keep the current webhook, or type remove to take it away.', 'wpcredits-program-manager' ),
			'password',
			'',
			'https://hooks.slack.com/services/…',
			__( 'Create a Slack app in the workspace, switch on Incoming Webhooks, add a webhook for the administrators\' channel and paste its address here; only an address on hooks.slack.com/services/ is accepted, and it is stored in the database and never sent to the browser. After every promotion one message names the mentors moved, with their WordPress.org profiles and Slack names. A message Slack refuses is kept and sent with the next one: with the daily check on, at the latest after the next daily check.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::text_row( 'checker_slack_channel', __( 'Channel to add them to', 'wpcredits-program-manager' ), $settings['checker_slack_channel'], __( 'Named in the message, e.g. #mentors, so the administrators know where to add the mentors.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Load the tool's own CSS and JS on its screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, $this->page_slug() ) ) {
			return;
		}

		wp_enqueue_style(
			'wpcpm-mentor-checker',
			WPCPM_PLUGIN_URL . 'assets/css/mentor-checker.css',
			array( 'wpcpm-admin' ),
			WPCPM_VERSION
		);

		wp_enqueue_script(
			'wpcpm-mentor-checker',
			WPCPM_PLUGIN_URL . 'assets/js/mentor-checker.js',
			array(),
			WPCPM_VERSION,
			true
		);

		$settings = self::config();

		// What the two promote buttons ask, and what is said when mentors were left out of a run: about Airtable's
		// mentors too until the site keeps the record, and about the applications alone from then on.
		if ( self::site_mode() ) {
			$confirm_apply = __( 'Where Make mentors from applications is on, this makes a mentor on this site of each selected applicant whose course shows. Continue?', 'wpcredits-program-manager' );
			$confirm_one   = __( 'Check this applicant again and, if their course shows, make them a mentor on this site?', 'wpcredits-program-manager' );
			/* translators: %s: why some mentors could not be read. */
			$left_out = __( 'Some mentors were left out of this run: %s', 'wpcredits-program-manager' );
		} else {
			$confirm_apply = sprintf(
				/* translators: %s: target status name, e.g. "Active". */
				__( 'This changes mentor statuses to "%s" in the shared Airtable base and, where Make mentors from applications is on, makes a mentor on this site of each selected application whose course shows. Continue?', 'wpcredits-program-manager' ),
				$settings['target_status']
			);
			$confirm_one = __( 'Re-check this mentor and, if their course shows, update their Airtable status or make them a mentor on this site?', 'wpcredits-program-manager' );
			/* translators: %s: why Airtable could not be read. */
			$left_out = __( 'Airtable could not be read, so its mentors were left out of this run: %s', 'wpcredits-program-manager' );
		}

		wp_localize_script(
			'wpcpm-mentor-checker',
			'wpcpmCheckerData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'starting'     => __( 'Reading the mentors to check…', 'wpcredits-program-manager' ),
					'checking'     => __( 'Reading WordPress.org profiles…', 'wpcredits-program-manager' ),
					/* translators: 1: mentors checked so far, 2: mentors in the run. */
					'progress'     => __( 'Checked %1$d of %2$d mentors.', 'wpcredits-program-manager' ),
					/* translators: 1: mentors checked so far, 2: mentors in the run, 3: percentage complete. */
					'count'        => __( '%1$d of %2$d · %3$d%%', 'wpcredits-program-manager' ),
					/* translators: 1: number who completed the course, 2: number needing attention, 3: elapsed time as m:ss. */
					'meta'         => __( '%1$d completed the course · %2$d need attention · %3$s elapsed', 'wpcredits-program-manager' ),
					'etaOne'       => __( 'about 1 minute left', 'wpcredits-program-manager' ),
					/* translators: %d: whole minutes remaining. */
					'etaMany'      => __( 'about %d minutes left', 'wpcredits-program-manager' ),
					'etaSoon'      => __( 'almost done', 'wpcredits-program-manager' ),
					'doneLabel'    => __( 'Finished', 'wpcredits-program-manager' ),
					'stoppedLabel' => __( 'Stopped', 'wpcredits-program-manager' ),
					/* translators: %d: number of mentors checked. */
					'done'         => __( 'Finished. Checked %d mentors.', 'wpcredits-program-manager' ),
					/* translators: %s: the error that stopped the run. */
					'failed'       => __( 'The run stopped: %s', 'wpcredits-program-manager' ),
					'promoting'    => __( 'Promoting…', 'wpcredits-program-manager' ),
					/* translators: %s: the mentor's name. */
					'promotedName' => __( 'Promoted %s.', 'wpcredits-program-manager' ),
					/* translators: %s: number of mentors promoted. */
					'promotedOne'  => _n( 'Promoted %s mentor.', 'Promoted %s mentors.', 1, 'wpcredits-program-manager' ),
					/* translators: %s: number of mentors promoted. */
					'promotedMany' => _n( 'Promoted %s mentor.', 'Promoted %s mentors.', 2, 'wpcredits-program-manager' ),
					'promote'      => __( 'Promote', 'wpcredits-program-manager' ),
					'confirmApply' => $confirm_apply,
					'confirmOne'   => $confirm_one,
					'leftOut'      => $left_out,
				),
			)
		);
	}

	/**
	 * Clear the cached profile results.
	 */
	public function handle_flush_cache() {
		$this->verify_request( 'wpcpm_checker_flush_cache' );

		WPCPM_Mentor_Checker_Profile::flush_cache();

		wp_safe_redirect( add_query_arg( 'wpcpm_notice', 'cache-flushed', $this->admin_url() ) );
		exit;
	}

	/**
	 * Discard the stored results of the last run.
	 */
	public function handle_clear_results() {
		$this->verify_request( 'wpcpm_checker_clear_results' );

		WPCPM_Mentor_Checker_Runner::clear_last_run();

		wp_safe_redirect( add_query_arg( 'wpcpm_notice', 'results-cleared', $this->admin_url() ) );
		exit;
	}

	/**
	 * AJAX: build the queue of mentors to check, the applications selected on this site first. The
	 * answer carries `airtable_error` when Airtable's mentors could not be read and were left out.
	 *
	 * While the record is frozen for the move a run that applies is refused with the freeze's line and nothing is
	 * started; a run that only checks still starts, since reading goes on.
	 */
	public function ajax_start_run() {
		$this->verify_ajax();

		$apply = ! empty( $_POST['apply'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().

		if ( $apply && WPCPM_Mentor_Checker_Runner::frozen() ) {
			wp_send_json_error( array( 'message' => WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message() ) );
		}

		$runner = new WPCPM_Mentor_Checker_Runner();
		$start  = $runner->start( $apply );

		if ( is_wp_error( $start ) ) {
			wp_send_json_error( array( 'message' => $start->get_error_message() ) );
		}

		$start['queue'] = array_map( array( $this, 'prepare_row_for_js' ), $start['queue'] );

		wp_send_json_success( $start );
	}

	/**
	 * AJAX: check one batch of mentors.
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

		$batch['rows'] = array_map( array( $this, 'prepare_row_for_js' ), $batch['rows'] );

		wp_send_json_success( $batch );
	}

	/**
	 * AJAX: re-check and promote a single mentor, or make a mentor of a single application. While the record is
	 * frozen for the move it is refused with the freeze's line, whatever the key, before anything is read.
	 */
	public function ajax_promote() {
		$this->verify_ajax();

		if ( WPCPM_Mentor_Checker_Runner::frozen() ) {
			wp_send_json_error( array( 'message' => WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message() ) );
		}

		$record_id = isset( $_POST['record_id'] ) ? sanitize_text_field( wp_unslash( $_POST['record_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().

		if ( ! WPCPM_Airtable::is_record_id( $record_id ) && 0 === WPCPM_Mentor_Checker_Runner::application_of( $record_id ) ) {
			$sentence = self::site_mode()
				? __( 'That does not look like a mentor application.', 'wpcredits-program-manager' )
				: __( 'That does not look like an Airtable record ID or an application.', 'wpcredits-program-manager' );

			wp_send_json_error( array( 'message' => $sentence ) );
		}

		$runner = new WPCPM_Mentor_Checker_Runner();
		$row    = $runner->verify_and_promote( $record_id );

		if ( is_wp_error( $row ) ) {
			wp_send_json_error( array( 'message' => $row->get_error_message() ) );
		}

		WPCPM_Mentor_Checker_Slack::flush();

		wp_send_json_success( array( 'row' => $this->prepare_row_for_js( $row ) ) );
	}

	/**
	 * AJAX: promote every mentor, and make a mentor of every application, the last run marked eligible.
	 *
	 * An application that waits for Make mentors from applications (`waits_for_switch()`) is left
	 * out, since a re-check would only answer that it waits; with nothing else to promote, the
	 * answer says the applications wait for the switch. A row that cannot be re-checked any more,
	 * an application that has left the selected state since the run or a record Airtable will not
	 * give back, comes back failed with the reason, drawn as the run drew it: its name, which for
	 * a site row the run read from the application, and its profile. While the record is frozen for the move it is
	 * refused with the freeze's line, before anything is read.
	 */
	public function ajax_promote_all() {
		$this->verify_ajax();

		if ( WPCPM_Mentor_Checker_Runner::frozen() ) {
			wp_send_json_error( array( 'message' => WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message() ) );
		}

		$run  = self::shown_run();
		$rows = isset( $run['rows'] ) ? $run['rows'] : array();
		$ids  = array();
		$last = array();
		$wait = 0;

		foreach ( $rows as $row ) {
			if ( ! isset( $row['action'] ) || 'eligible' !== $row['action'] || empty( $row['record_id'] ) ) {
				continue;
			}

			if ( WPCPM_Mentor_Checker_Runner::waits_for_switch( $row ) ) {
				++$wait;
				continue;
			}

			$ids[]                     = $row['record_id'];
			$last[ $row['record_id'] ] = $row;
		}

		if ( empty( $ids ) && $wait > 0 ) {
			wp_send_json_error( array( 'message' => __( 'Nobody is waiting to be promoted: the applications whose course shows wait until Make mentors from applications is switched on.', 'wpcredits-program-manager' ) ) );
		}

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No mentors are waiting to be promoted.', 'wpcredits-program-manager' ) ) );
		}

		$runner = new WPCPM_Mentor_Checker_Runner();

		// Every mentor of the press in one batch, so the views are rebuilt once for it.
		$updated = WPCPM_Mentor_Checker_Runner::rebuilt_once(
			function () use ( $runner, $ids, $last ) {
				$updated = array();
				$frozen  = false;

				foreach ( $ids as $record_id ) {
					// The freeze's own row before each mentor: this request read the freeze before the press, and one
					// begun since refuses this mentor and every one after it, as `verify_and_promote()` refuses one.
					$frozen = $frozen || WPCPM_Mentor_Checker_Runner::frozen_fresh();
					$result = $frozen ? WPCPM_Mentor_Checker_Runner::frozen_refusal() : $runner->verify_and_promote( $record_id );

					if ( is_wp_error( $result ) ) {
						$updated[] = $this->prepare_row_for_js(
							array(
								'action'      => 'failed',
								'action_note' => $result->get_error_message(),
							) + $last[ $record_id ]
						);
						continue;
					}

					$updated[] = $this->prepare_row_for_js( $result );
				}

				return $updated;
			}
		);

		// One message naming everyone this press moved, not one per mentor.
		WPCPM_Mentor_Checker_Slack::flush();

		wp_send_json_success( array( 'rows' => $updated ) );
	}

	/**
	 * Capability and nonce check for the form posts.
	 *
	 * @param string $action Nonce action.
	 */
	private function verify_request( $action ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Reject AJAX requests that are unauthenticated or lack a valid nonce.
	 */
	private function verify_ajax() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ) ), 403 );
		}

		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/**
	 * Add the rendered fragments the JS needs to a result row.
	 *
	 * @param array $row Result row.
	 * @return array
	 */
	public function prepare_row_for_js( array $row ) {
		$row         = self::normalize_row( $row );
		$row['html'] = $this->render_row( $row );

		return $row;
	}

	/**
	 * Fill in any keys a result row is missing.
	 *
	 * Rows come from three places - a batch, a manual promotion, and the stored log
	 * of an earlier run - so nothing downstream should assume a complete shape.
	 *
	 * @param array $row Result row.
	 * @return array
	 */
	private static function normalize_row( array $row ) {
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
	 * Render one result table row.
	 *
	 * @param array $row Result row.
	 * @return string
	 */
	private function render_row( array $row ) {
		$row = self::normalize_row( $row );

		$states = array(
			'pending'       => array(
				'label' => __( 'Queued', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--pending',
			),
			'completed'     => array(
				'label' => __( 'Completed', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--yes',
			),
			'not_completed' => array(
				'label' => __( 'Not completed', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--no',
			),
			'no_username'   => array(
				'label' => __( 'No username', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--warn',
			),
			'not_found'     => array(
				'label' => __( 'Profile not found', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--warn',
			),
			'error'         => array(
				'label' => __( 'Could not check', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-pill wpcpm-checker-pill--warn',
			),
		);

		$actions = array(
			'none'      => array(
				'label' => '-',
				'class' => '',
			),
			'eligible'  => array(
				'label' => __( 'Awaiting promotion', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--eligible',
			),
			'waiting'   => array(
				'label' => __( 'Waiting', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--waiting',
			),
			'promoted'  => array(
				'label' => __( 'Promoted', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--promoted',
			),
			'activated' => array(
				'label' => __( 'Made a mentor', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--activated',
			),
			'skipped'   => array(
				'label' => __( 'Skipped', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--skipped',
			),
			'failed'    => array(
				'label' => __( 'Failed', 'wpcredits-program-manager' ),
				'class' => 'wpcpm-checker-action wpcpm-checker-action--failed',
			),
		);

		// An application that waits for Make mentors from applications is drawn as waiting, which the
		// screen's count reads, and offered no Promote: a re-check would only answer that it waits, as
		// its note says.
		$shown  = WPCPM_Mentor_Checker_Runner::waits_for_switch( $row ) ? 'waiting' : $row['action'];
		$note   = WPCPM_Mentor_Checker_Runner::note_of( $row );
		$state  = isset( $states[ $row['state'] ] ) ? $states[ $row['state'] ] : $states['error'];
		$action = isset( $actions[ $shown ] ) ? $actions[ $shown ] : $actions['none'];

		ob_start();
		?>
		<tr data-record-id="<?php echo esc_attr( $row['record_id'] ); ?>" data-action="<?php echo esc_attr( $shown ); ?>">
			<td class="wpcpm-checker-col-name">
				<strong><?php echo esc_html( '' !== $row['name'] ? $row['name'] : __( '(unnamed)', 'wpcredits-program-manager' ) ); ?></strong>
			</td>
			<td class="wpcpm-checker-col-profile">
				<?php if ( '' !== $row['username'] ) : ?>
					<a href="<?php echo esc_url( 'https://profiles.wordpress.org/' . $row['username'] . '/' ); ?>" target="_blank" rel="noopener noreferrer">
						@<?php echo esc_html( $row['username'] ); ?>
					</a>
				<?php else : ?>
					<span class="wpcpm-checker-muted"><?php echo esc_html( '' !== $row['profile'] ? $row['profile'] : __( '(empty)', 'wpcredits-program-manager' ) ); ?></span>
				<?php endif; ?>
			</td>
			<td class="wpcpm-checker-col-course">
				<?php $is_pending = ( 'pending' === $row['state'] ); ?>
				<?php /* Only a queued row swaps its label for the spinner, so a resolved row keeps its pill if it is ever marked busy. */ ?>
				<span class="<?php echo esc_attr( $state['class'] ); ?><?php echo $is_pending ? ' wpcpm-checker-when-queued' : ''; ?>"><?php echo esc_html( $state['label'] ); ?></span>
				<?php if ( $is_pending ) : ?>
					<span class="wpcpm-checker-pill wpcpm-checker-pill--checking wpcpm-checker-when-checking">
						<span class="wpcpm-checker-spinner" aria-hidden="true"></span>
						<?php esc_html_e( 'Checking…', 'wpcredits-program-manager' ); ?>
					</span>
				<?php endif; ?>
				<?php if ( $row['timestamp'] > 0 ) : ?>
					<span class="wpcpm-checker-date"><?php echo esc_html( wp_date( get_option( 'date_format' ), $row['timestamp'] ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $row['message'] ) : ?>
					<span class="wpcpm-checker-note"><?php echo esc_html( $row['message'] ); ?></span>
				<?php endif; ?>
			</td>
			<td class="wpcpm-checker-col-status"><?php echo esc_html( $row['status'] ); ?></td>
			<td class="wpcpm-checker-col-action">
				<?php if ( '' !== $action['class'] ) : ?>
					<span class="<?php echo esc_attr( $action['class'] ); ?>"><?php echo esc_html( $action['label'] ); ?></span>
				<?php else : ?>
					<span class="wpcpm-checker-muted"><?php echo esc_html( $action['label'] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $note ) : ?>
					<span class="wpcpm-checker-note"><?php echo esc_html( $note ); ?></span>
				<?php endif; ?>
				<?php if ( 'eligible' === $shown && '' !== $row['record_id'] ) : ?>
					<button type="button" class="button button-small wpcpm-checker-promote" data-record-id="<?php echo esc_attr( $row['record_id'] ); ?>">
						<?php esc_html_e( 'Promote', 'wpcredits-program-manager' ); ?>
					</button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return trim( ob_get_clean() );
	}

	/**
	 * The summary line above the results: what the last run checked and found, each figure under the
	 * name the screen's script recounts it by (`data-stat`). While Make mentors from applications is
	 * off it also says how many applications wait for it, which are not awaiting promotion.
	 *
	 * @param array $summary What `WPCPM_Mentor_Checker_Runner::summarize()` answered.
	 * @param bool  $hidden  Whether the line starts hidden, as it does with no results.
	 */
	private function render_summary( array $summary, $hidden ) {
		$tiles = array(
			'checked'   => __( 'checked', 'wpcredits-program-manager' ),
			'completed' => __( 'completed the course', 'wpcredits-program-manager' ),
			'eligible'  => __( 'awaiting promotion', 'wpcredits-program-manager' ),
		);

		if ( ! WPCPM_Mentor_Activation::enabled() ) {
			$tiles['waiting'] = __( 'waiting for Make mentors from applications', 'wpcredits-program-manager' );
		}

		$tiles += array(
			'promoted'  => __( 'promoted', 'wpcredits-program-manager' ),
			'activated' => __( 'made a mentor', 'wpcredits-program-manager' ),
			'problems'  => __( 'need attention', 'wpcredits-program-manager' ),
		);

		printf( '<div class="wpcpm-checker-summary" id="wpcpm-checker-summary"%s>', $hidden ? ' hidden' : '' );

		foreach ( $tiles as $stat => $words ) {
			printf(
				'<span class="wpcpm-checker-stat"><b data-stat="%1$s">%2$s</b> %3$s</span>',
				esc_attr( $stat ),
				esc_html( number_format_i18n( isset( $summary[ $stat ] ) ? (int) $summary[ $stat ] : 0 ) ),
				esc_html( $words )
			);
		}

		echo '</div>';
	}

	/**
	 * Whether the plugin this tool replaces is still active.
	 *
	 * Both would schedule their own automatic check and scrape the same profiles, so
	 * it is worth saying out loud rather than letting the work silently double.
	 *
	 * @return bool
	 */
	private static function standalone_plugin_is_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'credits-program-mentor-checker/credits-program-mentor-checker.php' );
	}

	/**
	 * Render the tool's screen.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$settings   = self::config();
		$configured = self::is_configured();
		$site       = self::site_mode();
		$run        = self::shown_run();
		$rows       = isset( $run['rows'] ) ? $run['rows'] : array();
		$summary    = WPCPM_Mentor_Checker_Runner::summarize( $rows );
		$notice     = WPCPM_Request::key( 'wpcpm_notice' );
		?>
		<div class="wrap wpcpm-wrap wpcpm-checker-wrap">
			<h1><?php echo esc_html( $this->label() ); ?></h1>

			<?php if ( 'cache-flushed' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cached profile results cleared.', 'wpcredits-program-manager' ); ?></p></div>
			<?php elseif ( 'results-cleared' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Stored results cleared.', 'wpcredits-program-manager' ); ?></p></div>
			<?php endif; ?>

			<?php if ( self::standalone_plugin_is_active() ) : ?>
				<div class="notice notice-warning">
					<p>
						<strong><?php esc_html_e( 'The standalone Credits Program Mentor Checker plugin is still active.', 'wpcredits-program-manager' ); ?></strong>
						<?php esc_html_e( 'This tool replaces it. Both will run their own automatic check and read the same WordPress.org profiles twice, so deactivate the standalone plugin.', 'wpcredits-program-manager' ); ?>
						<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Open plugins', 'wpcredits-program-manager' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! $site && ! $configured ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						printf(
							/* translators: %s: link to the settings screen. */
							esc_html__( 'Airtable is not connected: the applications selected on this site are checked, Airtable\'s mentors are not, and a mentor made from an application gets no Airtable row until it is. %s', 'wpcredits-program-manager' ),
							'<a href="' . esc_url( WPCPM_Settings_Screen::settings_url( 'connection' ) ) . '">' . esc_html__( 'Open settings', 'wpcredits-program-manager' ) . '</a>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<p class="wpcpm-lede">
				<?php
				if ( $site ) {
					printf(
						/* translators: %s: course title. */
						esc_html__( 'Everyone whose mentor application is selected is looked up on WordPress.org. When their contribution history shows that they completed %s, they can be made a mentor on this site.', 'wpcredits-program-manager' ),
						'<em>' . esc_html( $settings['course_title'] ) . '</em>'
					);
				} else {
					printf(
						/* translators: 1: source status, 2: course title, 3: target status. */
						esc_html__( 'Every application selected on this site, and, until Stop checking mentors in Airtable is ticked, every mentor whose Airtable status is %1$s, is looked up on WordPress.org. Where the contribution history records completing %2$s, an application is made a mentor on this site, and an Airtable mentor\'s status is changed to %3$s.', 'wpcredits-program-manager' ),
						'<code>' . esc_html( $settings['source_status'] ) . '</code>',
						'<em>' . esc_html( $settings['course_title'] ) . '</em>',
						'<code>' . esc_html( $settings['target_status'] ) . '</code>'
					);
				}
				?>
			</p>

			<?php
			// Its settings at the top, under the sentence saying what a run does with them and above
			// the buttons that start one.
			$this->render_settings();
			?>

			<p class="description">
				<?php
				if ( $site ) {
					esc_html_e( 'Where Make mentors from applications is on, promoting makes a mentor on this site of each applicant whose course shows. It also sends them the invitation with the welcome, unless the account is an Administrator\'s or is not yet confirmed as the person\'s. "Report only" makes nobody a mentor: it notes on each application when it was checked and what was found.', 'wpcredits-program-manager' );
				} else {
					esc_html_e( 'Promoting writes to the shared Airtable base, so the token also needs the "data.records:write" scope, and, where Make mentors from applications is on, makes a mentor on this site of each application whose course shows and sends them the invitation with the welcome, unless the account is an Administrator\'s or is not yet confirmed as the person\'s. "Report only" writes nothing to Airtable and makes nobody a mentor: it notes on each application when it was checked and what was found.', 'wpcredits-program-manager' );
				}
				?>
			</p>

			<div class="wpcpm-checker-controls">
				<button type="button" class="button button-primary" id="wpcpm-checker-run-dry">
					<?php esc_html_e( 'Run check (report only)', 'wpcredits-program-manager' ); ?>
				</button>
				<button type="button" class="button" id="wpcpm-checker-run-apply">
					<?php
					if ( $site ) {
						esc_html_e( 'Run check and make mentors', 'wpcredits-program-manager' );
					} else {
						printf(
							/* translators: %s: target status name. */
							esc_html__( 'Run check and promote to %s', 'wpcredits-program-manager' ),
							esc_html( $settings['target_status'] )
						);
					}
					?>
				</button>
				<button type="button" class="button" id="wpcpm-checker-promote-all" <?php disabled( 0 === $summary['eligible'] ); ?>>
					<?php esc_html_e( 'Promote all eligible', 'wpcredits-program-manager' ); ?>
					<span id="wpcpm-checker-eligible-count">(<?php echo esc_html( number_format_i18n( $summary['eligible'] ) ); ?>)</span>
				</button>

				<?php
				// Each of the two forms prints its nonce under the name its handler reads, in a field with
				// an id of its own: `wp_nonce_field()` gives its field its name as its id, which the two
				// forms would give to two elements of the screen.
				?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="wpcpm-checker-inline-form">
					<input type="hidden" id="wpcpm-checker-flush-nonce" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'wpcpm_checker_flush_cache' ) ); ?>" />
					<?php wp_referer_field(); ?>
					<input type="hidden" name="action" value="wpcpm_checker_flush_cache" />
					<button type="submit" class="button button-link"><?php esc_html_e( 'Clear cached profile results', 'wpcredits-program-manager' ); ?></button>
				</form>

				<?php if ( ! empty( $rows ) ) : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="wpcpm-checker-inline-form">
						<input type="hidden" id="wpcpm-checker-clear-nonce" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'wpcpm_checker_clear_results' ) ); ?>" />
						<?php wp_referer_field(); ?>
						<input type="hidden" name="action" value="wpcpm_checker_clear_results" />
						<button type="submit" class="button button-link"><?php esc_html_e( 'Clear results', 'wpcredits-program-manager' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<p class="wpcpm-checker-status" id="wpcpm-checker-status" role="status" aria-live="polite">
				<?php
				if ( ! empty( $run['started'] ) ) {
					printf(
						/* translators: 1: human-readable time difference, 2: "report only" or "promoting" mode label. */
						esc_html__( 'Last run %1$s ago (%2$s).', 'wpcredits-program-manager' ),
						esc_html( human_time_diff( (int) $run['started'], time() ) ),
						empty( $run['apply'] ) ? esc_html__( 'report only', 'wpcredits-program-manager' ) : esc_html__( 'promoting', 'wpcredits-program-manager' )
					);

					if ( ! empty( $run['is_partial'] ) ) {
						echo ' <strong>' . esc_html__( 'This run did not finish.', 'wpcredits-program-manager' ) . '</strong>';
					}
				}

				$slack = WPCPM_Mentor_Checker_Slack::status_sentence();

				if ( '' !== $slack ) {
					echo ' ' . esc_html( $slack );
				}
				?>
			</p>

			<?php
			// Above the results: Airtable's mentors were left out of the last run, so a list that reads as
			// complete is not. The screen fills it in for a run it starts (`assets/js/mentor-checker.js`).
			$left_out = ! empty( $run['airtable_error'] ) ? sprintf(
				/* translators: %s: why Airtable could not be read. */
				__( 'Airtable could not be read, so its mentors were left out of this run: %s', 'wpcredits-program-manager' ),
				(string) $run['airtable_error']
			) : '';
			?>
			<p class="wpcpm-warning wpcpm-checker-left-out" id="wpcpm-checker-left-out" role="status"<?php echo '' === $left_out ? ' hidden' : ''; ?>><?php echo esc_html( $left_out ); ?></p>

			<div class="wpcpm-checker-progress" id="wpcpm-checker-progress" hidden>
				<div class="wpcpm-checker-progress__head">
					<span class="wpcpm-checker-progress__label" id="wpcpm-checker-progress-label"></span>
					<span class="wpcpm-checker-progress__count" id="wpcpm-checker-progress-count"></span>
				</div>
				<progress class="wpcpm-checker-progress__bar" id="wpcpm-checker-progress-bar" aria-labelledby="wpcpm-checker-progress-label" max="100" value="0"></progress>
				<div class="wpcpm-checker-progress__meta">
					<span id="wpcpm-checker-progress-meta"></span>
					<span class="wpcpm-checker-progress__eta" id="wpcpm-checker-progress-eta"></span>
				</div>
			</div>

			<?php $this->render_summary( $summary, empty( $rows ) ); ?>

			<table class="wp-list-table widefat striped wpcpm-checker-results">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Mentor', 'wpcredits-program-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'WordPress.org', 'wpcredits-program-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Course', 'wpcredits-program-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'wpcredits-program-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Outcome', 'wpcredits-program-manager' ); ?></th>
					</tr>
				</thead>
				<tbody id="wpcpm-checker-results-body">
					<?php if ( empty( $rows ) ) : ?>
						<tr class="wpcpm-checker-empty-row">
							<td colspan="5"><?php echo $site ? esc_html__( 'No results yet. Run a check to see where each selected application stands.', 'wpcredits-program-manager' ) : esc_html__( 'No results yet. Run a check to see where each vetted mentor and each selected application stands.', 'wpcredits-program-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php echo $this->render_row( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_row(). ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
