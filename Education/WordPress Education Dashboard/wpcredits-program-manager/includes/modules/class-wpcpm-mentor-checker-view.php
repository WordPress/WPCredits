<?php
/**
 * The Mentor Status Checker on the Administrator Dashboard, at `?wpcpm_view=mentor-status-checker`: the button that
 * starts a check, who the last one found ready to be a mentor, and the press that makes them one.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Mentor Status Checker view.
 *
 * It draws what `WPCPM_Mentor_Checker_Runner` kept of the last run and changes none of it: the reading, the batches, the
 * locks and the Slack message are the tool's (`WPCPM_Mentor_Checker`). A person is in one list at a time, and which one is
 * decided when the page is drawn, from the row and from where their application stands now, so nobody who was dealt with
 * somewhere else is offered again.
 *
 * The wp-admin screen draws this same view while the dashboard has no page.
 */
final class WPCPM_Mentor_Checker_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'mentor-status-checker';

	/** The name a press's way back knows the lists' arguments by; no address ever holds it. */
	const ARG_SHOW = 'wpcpm_checker_show';

	/** Which of the ready are drawn selected: `1` for the page's, `WPCPM_List_State::EVERY`, or `KEPT`. */
	const ARG_ALL = 'wpcpm_checker_all';

	/** Who was selected before a press that could not do them all. */
	const KEPT = 'kept';

	/** The bar over the ready, and the boxes' field with the people selected on other pages. */
	const BAR          = 'wpcpm-checker-make';
	const FIELD_PEOPLE = 'wpcpm_checker_people';
	const FIELD_OTHERS = 'wpcpm_checker_others';

	/** A row's key: an application of this site, or a record of Airtable. */
	const KEY = '/^(?:app-[1-9][0-9]*|rec[A-Za-z0-9]{14})\z/';

	/** The lists, by the end of their address arguments' prefix and of their anchor. */
	const READY  = 'ready';
	const NOT    = 'not';
	const UNREAD = 'unread';
	const DONE   = 'done';

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		self::enqueue();

		$until  = WPCPM_Mentor_Checker_Runner::running();
		$run    = WPCPM_Mentor_Checker::shown_run();
		$groups = self::groups( (array) ( $run['rows'] ?? array() ) );
		$said   = WPCPM_Flash::take( WPCPM_Mentor_Checker_Press::SAID );
		$said   = is_array( $said ) ? $said : array();

		self::render_head( (string) ( $frame['page_name'] ?? '' ) );

		if ( is_callable( $frame['messages'] ?? null ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( isset( $said['tone'], $said['text'] ) ) {
			echo WPCPM_Dashboard_Card::message( (string) $said['tone'], (string) $said['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}

		self::render_warnings( $run );
		self::render_run( $run, $groups, $until );

		// A check that has read nobody yet has no lists: "Nobody is ready" would be said of people it has still to read.
		if ( empty( $run['started'] ) || ( ! empty( $run['is_partial'] ) && array() === array_filter( $groups ) ) ) {
			return;
		}

		// The script puts all of this out of sight while a check started on the page runs.
		echo '<div class="wpcpm-checker-results" id="wpcpm-checker-results">';
		self::render_lists( $groups, array_map( 'strval', (array) ( $said['rows'] ?? array() ) ), ! empty( $run['is_partial'] ) );

		if ( 0 === $until ) {
			self::render_end();
		}

		echo '</div>';
	}

	/**
	 * The view's address with nothing chosen: the dashboard's page, or the wp-admin screen while there is none.
	 *
	 * @return string Not escaped.
	 */
	public static function url(): string {
		return (string) WPCPM_Mentor_Checker_Cards::page_url();
	}

	/**
	 * Load what the page needs, from the page itself, so that no other page has it.
	 */
	private static function enqueue(): void {
		WPCPM_UI::register_assets();
		wp_enqueue_style( 'wpcpm-mentor-checker', WPCPM_PLUGIN_URL . 'assets/css/mentor-checker.css', array( WPCPM_UI::STYLE ), WPCPM_VERSION );
		wp_enqueue_script( 'wpcpm-mentor-checker', WPCPM_PLUGIN_URL . 'assets/js/mentor-checker.js', array(), WPCPM_VERSION, true );
		wp_localize_script(
			'wpcpm-mentor-checker',
			'wpcpmCheckerData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( WPCPM_Mentor_Checker::NONCE ),
				'page'    => self::url(),
				'i18n'    => array(
					'keep'     => __( 'The check has started. Keep this page open until it is finished.', 'wpcredits-program-manager' ),
					'starting' => __( 'Looking up who to check', 'wpcredits-program-manager' ),
					'checking' => __( 'Reading the profiles', 'wpcredits-program-manager' ),
					/* translators: 1: people checked so far, 2: people in the check. */
					'progress' => __( '%1$d of %2$d people are checked.', 'wpcredits-program-manager' ),
					/* translators: 1: people checked so far, 2: people in the check, 3: a percentage. */
					'count'    => __( '%1$d of %2$d, %3$d%%', 'wpcredits-program-manager' ),
					/* translators: 1: how many completed the course, 2: how many profiles could not be read, 3: the time since the start, as m:ss. */
					'meta'     => __( '%1$d completed the course, %2$d could not be read, %3$s so far', 'wpcredits-program-manager' ),
					'etaOne'   => __( 'about 1 minute left', 'wpcredits-program-manager' ),
					/* translators: %d: whole minutes, 2 or more. */
					'etaMany'  => __( 'about %d minutes left', 'wpcredits-program-manager' ),
					'etaSoon'  => __( 'almost done', 'wpcredits-program-manager' ),
					'done'     => __( 'The check is finished. The page is loading the results.', 'wpcredits-program-manager' ),
					/* translators: %s: why, a sentence. */
					'failed'   => __( 'The check stopped: %s', 'wpcredits-program-manager' ),
					'answer'   => __( 'The site did not answer. Try again in a minute.', 'wpcredits-program-manager' ),
					'see'      => __( 'See who was checked before it stopped', 'wpcredits-program-manager' ),
				),
			)
		);
	}

	/*
	 * Who is in which list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The last run's rows by list. Those a press could not make mentors come first among the ready.
	 *
	 * @param array[] $rows The rows.
	 * @return array<string, array[]> A row for each, as `WPCPM_Mentor_Checker::normalize_row()` gives it, with `now`: what
	 *                                became of an application that is selected no more, '' for the others.
	 */
	public static function groups( array $rows ): array {
		$out  = array(
			self::READY  => array(),
			self::NOT    => array(),
			self::UNREAD => array(),
			self::DONE   => array(),
		);
		$last = array();
		$ids  = array_values( array_filter( array_map( array( 'WPCPM_Mentor_Checker_Runner', 'application_of' ), array_column( $rows, 'record_id' ) ) ) );

		if ( array() !== $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, true );
		}

		foreach ( $rows as $row ) {
			$row        = WPCPM_Mentor_Checker::normalize_row( (array) $row );
			$row['now'] = self::since( $row );

			if ( '' !== $row['now'] || in_array( $row['action'], array( 'promoted', 'activated', 'skipped' ), true ) ) {
				$out[ self::DONE ][] = $row;
			} elseif ( in_array( $row['state'], array( 'no_username', 'not_found', 'error' ), true ) ) {
				$out[ self::UNREAD ][] = $row;
			} elseif ( ! $row['completed'] ) {
				$out[ self::NOT ][] = $row;
			} elseif ( 'failed' === $row['action'] ) {
				$out[ self::READY ][] = $row;
			} else {
				$last[] = $row;
			}
		}

		$out[ self::READY ] = array_merge( $out[ self::READY ], $last );

		return $out;
	}

	/**
	 * What became of a row's application since the check, when it is selected no more and the row does not say.
	 *
	 * @param array $row A row.
	 * @return string '' for an application that is still selected, one the row speaks of, and a mentor from Airtable.
	 */
	private static function since( array $row ): string {
		$id = WPCPM_Mentor_Checker_Runner::application_of( $row['record_id'] );

		if ( 0 === $id || in_array( $row['action'], array( 'activated', 'skipped' ), true ) ) {
			return '';
		}

		$post  = WPCPM_Mentor_Application::application( $id );
		$state = null === $post ? '' : WPCPM_Mentor_Application::state_of( $post );

		if ( WPCPM_Mentor_Application::STATE_SELECTED === $state ) {
			return '';
		}

		return WPCPM_Mentor_Application::STATE_ACTIVE === $state ? __( 'Made a mentor since the check.', 'wpcredits-program-manager' ) : __( 'No longer waiting for the course.', 'wpcredits-program-manager' );
	}

	/**
	 * The keys of the ready who can be selected: nobody while a check runs, which reads them again, or while the record is
	 * frozen for the move, and no application while Make mentors from applications is off.
	 *
	 * @param array[] $ready The ready.
	 * @return string[]
	 */
	public static function open_keys( array $ready ): array {
		if ( WPCPM_Mentor_Checker_Runner::running() > 0 || WPCPM_Mentor_Checker_Runner::frozen() ) {
			return array();
		}

		$makes = WPCPM_Mentor_Activation::enabled();
		$out   = array();

		foreach ( $ready as $row ) {
			if ( 1 === preg_match( self::KEY, (string) $row['record_id'] ) && ( $makes || 0 === WPCPM_Mentor_Checker_Runner::application_of( $row['record_id'] ) ) ) {
				$out[] = (string) $row['record_id'];
			}
		}

		return $out;
	}

	/*
	 * The head, the warnings and the check
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: what a check does, and under it what the daily one does by itself and when it runs next. The line has the
	 * id the settings had on the wp-admin screen, so an old link to them lands on the way to them.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( string $page_name ): void {
		$config = WPCPM_Mentor_Checker::config();
		$lede   = WPCPM_Mentor_Checker::site_mode()
			? __( 'A check reads the WordPress.org profile of everyone approved for the mentor course, and finds who has completed it.', 'wpcredits-program-manager' )
			/* translators: %s: a status of a mentor in Airtable, such as "Vetted". */
			: sprintf( __( 'A check reads the WordPress.org profile of everyone approved for the mentor course, and of every mentor whose status in Airtable is %s, and finds who has completed it.', 'wpcredits-program-manager' ), $config['source_status'] );

		if ( ! $config['cron_enabled'] ) {
			$daily = __( 'It runs only when you start it: the daily check is off.', 'wpcredits-program-manager' );
		} elseif ( $config['cron_promotes'] && ( WPCPM_Mentor_Activation::enabled() || ! WPCPM_Mentor_Checker::site_mode() ) ) {
			$daily = __( 'It also runs by itself once a day, and makes a mentor of everyone it finds ready.', 'wpcredits-program-manager' );
		} else {
			$daily = __( 'It also runs by itself once a day, and leaves making mentors to you.', 'wpcredits-program-manager' );
		}

		$next = $config['cron_enabled'] ? WPCPM_Mentor_Checker_Runner::next_daily() : 0;

		if ( $next > time() ) {
			/* translators: %s: a date and time. */
			$daily .= ' ' . sprintf( __( 'It runs next on %s.', 'wpcredits-program-manager' ), WPCPM_Dates::moment( $next ) );
		} elseif ( $next > 0 ) {
			$daily .= ' ' . __( 'It is due now.', 'wpcredits-program-manager' );
		}

		$title = __( 'Mentor Status Checker', 'wpcredits-program-manager' );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		echo '<p class="wpcpm-head__title">' . esc_html( $title ) . '</p>';
		echo '<p class="wpcpm-head__lede">' . trim( esc_html( $lede ) . ' ' . WPCPM_Guide_Jobs::link( 'mentor-checker', $title ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_Guide_Jobs::link().
		echo '<p class="wpcpm-head__facts" id="settings">' . esc_html( $daily ) . ' ' . WPCPM_Settings_View::link( WPCPM_Mentor_Checker_Cards::DAILY, __( 'Settings of the check', 'wpcredits-program-manager' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_Settings_View::link().
		echo '</div></header>';
	}

	/**
	 * What stands in the way of a check, or of making mentors.
	 *
	 * @param array $run The last run.
	 */
	private static function render_warnings( array $run ): void {
		$out = '';

		if ( WPCPM_Mentor_Checker::standalone_plugin_is_active() ) {
			$out .= self::warning(
				__( 'The standalone Credits Program Mentor Checker plugin is still active. This page replaces it: with both, every profile is read twice. Deactivate the plugin.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Open plugins', 'wpcredits-program-manager' ) . '</a>'
			);
		}

		if ( ! WPCPM_Mentor_Checker::site_mode() && ! WPCPM_Mentor_Checker::is_configured() ) {
			$out .= self::warning(
				__( 'Airtable is not connected: the applications approved on this site are checked and Airtable\'s mentors are not. A mentor made from an application gets no Airtable row until it is.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( WPCPM_Settings_Screen::settings_url( 'connection' ) ) . '">' . esc_html__( 'Open settings', 'wpcredits-program-manager' ) . '</a>'
			);
		}

		if ( ! empty( $run['airtable_error'] ) ) {
			/* translators: %s: why Airtable could not be read. */
			$out .= self::warning( sprintf( __( 'Airtable could not be read, so its mentors were left out of this check: %s', 'wpcredits-program-manager' ), (string) $run['airtable_error'] ) );
		}

		if ( WPCPM_Mentor_Checker_Runner::frozen() ) {
			$out .= self::warning( WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message() );
		} elseif ( ! WPCPM_Mentor_Activation::enabled() ) {
			$out .= self::warning(
				__( 'No applicant becomes a mentor now: Make mentors from applications is off.', 'wpcredits-program-manager' ),
				WPCPM_Settings_View::link( 'mentor-applications', __( 'Change it in Settings', 'wpcredits-program-manager' ) )
			);
		}

		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in warning().
	}

	/**
	 * One warning, with where to go about it. It stands on the page from the start, so a screen reader is not told of it
	 * as of something new.
	 *
	 * @param string $text The words.
	 * @param string $link Escaped markup, or ''.
	 * @return string Escaped markup.
	 */
	private static function warning( string $text, string $link = '' ): string {
		return '<p class="wpcpm-dashboard__message wpcpm-dashboard__message--warning is-warning" data-wpcpm-said>' . esc_html( $text ) . ( '' === $link ? '' : ' ' . $link ) . '</p>';
	}

	/**
	 * When the last check ran and what it found, the button that starts one, and its progress beside it. Starting one
	 * takes JavaScript, so the script shows the button and a browser without it gets a sentence. While a check is at work,
	 * by itself or in another window, a link to see how far it is stands in the button's place.
	 *
	 * @param array $run    The last run.
	 * @param array $groups Its rows by list.
	 * @param int   $until  When a check at work counts as stopped if it reads nobody else, 0 when none is.
	 */
	private static function render_run( array $run, array $groups, int $until ): void {
		$slack = (string) WPCPM_Mentor_Checker_Slack::status_sentence();

		echo '<div class="wpcpm-checker-run">';
		echo '<div id="wpcpm-checker-last">' . WPCPM_UI::intro( WPCPM_Mentor_Checker_Press::last_words( $run, $groups, $until > 0 ) ) . ( '' === $slack ? '' : WPCPM_UI::intro( $slack, 'muted' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( $until > 0 ) {
			$see = WPCPM_UI::button(
				array(
					'label' => __( 'See how far it is', 'wpcredits-program-manager' ),
					'href'  => self::url(),
				)
			);

			/* translators: %s: a date and time. A minute is the least it shows, so the minute after is named. */
			$free = sprintf( __( 'If it has stopped, you can start a new one from %s.', 'wpcredits-program-manager' ), WPCPM_Dates::moment( $until + MINUTE_IN_SECONDS - 1 ) );

			echo '<div class="wpcpm-checker-start">' . WPCPM_UI::actions( array( $see ), $free ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return;
		}

		$button = WPCPM_UI::button(
			array(
				'label' => __( 'Check the profiles now', 'wpcredits-program-manager' ),
				'type'  => 'button',
				'id'    => 'wpcpm-checker-start',
			)
		);
		$does   = __( 'It reads again every profile that does not show the course yet, and changes nothing.', 'wpcredits-program-manager' );

		echo '<div class="wpcpm-checker-start" id="wpcpm-checker-start-line" hidden>' . WPCPM_UI::actions( array( $button ), $does ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		?>
		<div class="wpcpm-checker-progress" id="wpcpm-checker-progress" hidden>
			<p class="wpcpm-checker-progress__line"><span class="wpcpm-checker-progress__label" id="wpcpm-checker-progress-label"></span> <span id="wpcpm-checker-progress-count"></span></p>
			<progress class="wpcpm-checker-progress__bar" id="wpcpm-checker-progress-bar" aria-labelledby="wpcpm-checker-progress-label" max="100" value="0"></progress>
			<p class="wpcpm-checker-progress__line wpcpm-checker-progress__line--meta"><span id="wpcpm-checker-progress-meta"></span> <span id="wpcpm-checker-progress-eta"></span></p>
		</div>
		</div>
		<p class="wpcpm-checker-status" id="wpcpm-checker-status" role="status"></p>
		<?php
		$off = WPCPM_Mentor_Checker::config()['cron_enabled']
			? __( 'Starting a check needs JavaScript, which is off in this browser. The daily check does not need it.', 'wpcredits-program-manager' )
			: __( 'Starting a check needs JavaScript, which is off in this browser.', 'wpcredits-program-manager' );

		echo '<noscript>' . WPCPM_UI::intro( $off ) . '</noscript></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
	}

	/*
	 * The lists
	 * --------------------------------------------------------------------
	 */

	/**
	 * The ready, and the others in folds under them. A fold is open when its address asks for one of its pages, and when
	 * it holds somebody the last press has something to say about.
	 *
	 * @param array    $groups The rows by list.
	 * @param string[] $told   The keys of those the last press speaks of.
	 * @param bool     $part   Whether the check has not read everyone.
	 */
	private static function render_lists( array $groups, array $told, bool $part ): void {
		$states = array();
		$pages  = array();
		$args   = array();

		foreach ( $groups as $list => $rows ) {
			$states[ $list ] = WPCPM_List_State::read( 'wpcpm_checker_' . $list, array(), '', 'asc', null, get_current_user_id() );
			$pages[ $list ]  = WPCPM_List_State::slice( $rows, $states[ $list ] );
			$args[ $list ]   = WPCPM_List_State::args( $states[ $list ] );
		}

		self::render_ready( $groups[ self::READY ], $pages[ self::READY ], $states[ self::READY ], $args, $part );

		$folds = array(
			/* translators: %s: how many people the list holds, 1 or more. */
			self::NOT    => array( __( 'Not ready (%s)', 'wpcredits-program-manager' ), __( 'Their profiles do not show the completed course yet.', 'wpcredits-program-manager' ) ),
			/* translators: %s: how many people the list holds, 1 or more. */
			self::UNREAD => array( __( 'Could not be read (%s)', 'wpcredits-program-manager' ), __( 'The check could not tell whether they have completed the course. The reason is beside each name.', 'wpcredits-program-manager' ) ),
			/* translators: %s: how many people the list holds, 1 or more. */
			self::DONE   => array( __( 'Already dealt with (%s)', 'wpcredits-program-manager' ), __( 'They were in the last check, and nothing waits for you unless the note says so.', 'wpcredits-program-manager' ) ),
		);

		echo '<div class="wpcpm-checker-folds">';

		foreach ( $folds as $list => $words ) {
			if ( array() === $groups[ $list ] ) {
				continue;
			}

			$asked = '' !== WPCPM_Request::key( 'wpcpm_checker_' . $list . '_page' ) || '' !== WPCPM_Request::key( 'wpcpm_checker_' . $list . '_rows' );

			$open = WPCPM_UI::inner_open(
				array(
					'title' => sprintf( $words[0], number_format_i18n( count( $groups[ $list ] ) ) ),
					'id'    => 'wpcpm-checker-' . $list,
					'open'  => $asked || array() !== array_intersect( $told, array_column( $groups[ $list ], 'record_id' ) ),
				)
			);

			echo $open . WPCPM_UI::intro( $words[1] ) . self::table( $list, $pages[ $list ] ) . self::paging( $list, $states[ $list ], $pages[ $list ], $args ) . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in table().
		}

		echo '</div>';

		if ( ! $part && WPCPM_Mentor_Checker::site_mode() ) {
			$way = '<a href="' . esc_url( WPCPM_Admin_Redirects::mentors( 'queue' ) ) . '">' . esc_html__( 'Mentor applications', 'wpcredits-program-manager' ) . '</a>';

			echo WPCPM_UI::intro( '', '', '', esc_html__( 'Somebody who is in none of these lists was not approved yet when the check ran.', 'wpcredits-program-manager' ) . ' ' . $way, 'wpcpm-checker-none' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
		}
	}

	/**
	 * The ready: a box each, under the bar whose button names how many it makes mentors.
	 *
	 * @param array[] $rows  Every one of them.
	 * @param array   $page  The page of them drawn.
	 * @param array   $state The list's state.
	 * @param array   $args  Every list's address arguments, by list.
	 * @param bool    $part  Whether the check has not read everyone.
	 */
	private static function render_ready( array $rows, array $page, array $state, array $args, bool $part ): void {
		/* translators: %s: how many people the list holds, 0 or more. */
		echo WPCPM_UI::heading( sprintf( __( 'Ready (%s)', 'wpcredits-program-manager' ), number_format_i18n( count( $rows ) ) ), 'h2', 'wpcpm-checker-ready' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( $part ? __( 'Nobody is ready so far.', 'wpcredits-program-manager' ) : __( 'Nobody is ready.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$all  = self::open_keys( $rows );
		$open = array_values( array_intersect( array_column( $page['rows'], 'record_id' ), $all ) );
		$list = self::paging( self::READY, $state, $page, $args );

		if ( array() === $all ) {
			echo self::table( self::READY, $page ) . $list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in table() and paging().

			return;
		}

		$on    = self::chosen( $all, $open );
		$rest  = array_values( array_diff( $on, $open ) );
		$here  = WPCPM_List_State::address( self::url(), array_merge( ...array_values( $args ) ) );
		$links = WPCPM_List_State::pick_links(
			$here,
			self::ARG_ALL,
			self::BAR,
			array(
				'page'  => count( $open ),
				'on'    => count( $on ) - count( $rest ),
				'rest'  => count( $rest ),
				'whole' => count( $all ),
				'pages' => $page['pages'],
			)
		);
		$jump  = WPCPM_UI::pick_jump(
			array(
				'id'    => self::BAR,
				'label' => __( 'Make mentors', 'wpcredits-program-manager' ),
			)
		);

		echo WPCPM_UI::picks_open() . self::bar( $links, $rest, $args ) . self::table( self::READY, $page, $open, $on ) . $list . $jump . WPCPM_UI::picks_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in bar(), table() and paging().
	}

	/**
	 * Who of the ready is drawn selected, as `ARG_ALL` says.
	 *
	 * @param string[] $all  Who can be selected on every page.
	 * @param string[] $open Who can be on the page drawn.
	 * @return string[]
	 */
	private static function chosen( array $all, array $open ): array {
		$asked = WPCPM_Request::key( self::ARG_ALL );

		if ( self::KEPT === $asked ) {
			return array_values( array_intersect( $all, (array) ( WPCPM_Flash::peek_kept( WPCPM_Mentor_Checker_Press::KEPT )['values']['ids'] ?? array() ) ) );
		}

		if ( WPCPM_List_State::EVERY === $asked ) {
			return $all;
		}

		return '' !== $asked ? $open : array();
	}

	/**
	 * The bar over the ready. Who is selected on another page is out of sight, so its form holds them.
	 *
	 * @param array    $links `WPCPM_List_State::pick_links()`.
	 * @param string[] $rest  Who is selected on other pages.
	 * @param array    $args  Every list's address arguments, by list.
	 * @return string Escaped markup.
	 */
	private static function bar( array $links, array $rest, array $args ): string {
		return WPCPM_UI::pick_bar(
			array(
				'id'         => self::BAR,
				'action'     => admin_url( 'admin-post.php' ),
				'label'      => __( 'Make mentors of the people who are ready', 'wpcredits-program-manager' ),
				'hint'       => __( 'Select them in the list below.', 'wpcredits-program-manager' ) . ' ' . WPCPM_Mentor_Checker_Press::effect(),
				'next'       => WPCPM_Mentor_Checker_Press::effect(),
				'hidden'     => self::carried( WPCPM_Mentor_Checker_Press::ACTION, array_merge( ...array_values( $args ) ) )
					. ( array() === $rest ? '' : '<input type="hidden" name="' . esc_attr( self::FIELD_OTHERS ) . '" value="' . esc_attr( implode( ' ', $rest ) ) . '" />' ),
				'button'     => __( 'Make mentors', 'wpcredits-program-manager' ),
				'button_one' => __( 'Make 1 person a mentor', 'wpcredits-program-manager' ),
				/* translators: %s: how many people are selected, 2 or more. */
				'button_on'  => __( 'Make %s people mentors', 'wpcredits-program-manager' ),
				'confirm'    => WPCPM_Mentor_Checker_Press::question(),
				'once'       => __( 'Working', 'wpcredits-program-manager' ),
			) + $links
		);
	}

	/**
	 * One list's table.
	 *
	 * @param string   $list One of the lists.
	 * @param array    $page `WPCPM_List_State::slice()`.
	 * @param string[] $open Who can be selected; nobody draws no box.
	 * @param string[] $on   Who is.
	 * @return string Escaped markup.
	 */
	private static function table( string $list, array $page, array $open = array(), array $on = array() ): string {
		$failed  = self::READY === $list && in_array( 'failed', array_column( $page['rows'], 'action' ), true );
		$widths  = $failed ? array( '27%', '23%' ) : array( '33%', '31%' ); // The reason of a failure needs room; else the lists stand in line.
		$columns = array(
			'name'    => array(
				'label'  => __( 'Applicant', 'wpcredits-program-manager' ),
				'header' => 'row',
				'width'  => $widths[0],
			),
			'profile' => array(
				'label' => __( 'WordPress.org', 'wpcredits-program-manager' ),
				'width' => $widths[1],
			),
		);

		if ( self::READY === $list ) {
			$columns['course'] = array(
				'label' => __( 'Course completed', 'wpcredits-program-manager' ),
				'kind'  => 'date',
			);
		}

		if ( ! WPCPM_Mentor_Checker::site_mode() ) {
			$columns['status'] = array( 'label' => __( 'Status in Airtable', 'wpcredits-program-manager' ) );
		}

		if ( self::READY !== $list || $failed ) {
			$columns['note'] = array( 'label' => self::NOT === $list || self::UNREAD === $list ? __( 'What the check found', 'wpcredits-program-manager' ) : __( 'Status', 'wpcredits-program-manager' ) );
		}

		foreach ( $columns as $key => $column ) {
			$columns[ $key ] = $column + array(
				'key'  => $key,
				'kind' => 'text',
			);
		}

		$captions = array(
			self::READY  => __( 'Ready to be mentors', 'wpcredits-program-manager' ),
			self::NOT    => __( 'Not ready', 'wpcredits-program-manager' ),
			self::UNREAD => __( 'Could not be read', 'wpcredits-program-manager' ),
			self::DONE   => __( 'Already dealt with', 'wpcredits-program-manager' ),
		);
		$out      = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => $captions[ $list ] ) );

		foreach ( $page['rows'] as $row ) {
			$out .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$cell = self::cell( $key, $list, $row );

				if ( 'name' === $key && in_array( $row['record_id'], $open, true ) ) {
					$box  = array(
						'form'  => self::BAR,
						'name'  => self::FIELD_PEOPLE,
						'value' => $row['record_id'],
						/* translators: %s: a person's name. What a screen reader says for the box that selects them. */
						'label' => sprintf( __( 'Select %s', 'wpcredits-program-manager' ), self::name_of( $row ) ),
						'on'    => in_array( $row['record_id'], $on, true ),
					);
					$cell = WPCPM_UI::pick_cell( WPCPM_UI::pick( $box ), $cell );
				}

				$out .= '' === $cell ? WPCPM_UI::cell( $column, esc_html( 'course' === $key ? __( 'Date not known', 'wpcredits-program-manager' ) : __( 'Not recorded', 'wpcredits-program-manager' ) ), 'empty' ) : WPCPM_UI::cell( $column, $cell );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * One cell of a row.
	 *
	 * @param string $key  The column.
	 * @param string $list The list.
	 * @param array  $row  The row.
	 * @return string Escaped markup; '' for what is not recorded.
	 */
	private static function cell( string $key, string $list, array $row ): string {
		switch ( $key ) {
			case 'name':
				$name = WPCPM_UI::breakable( self::name_of( $row ) );
				$id   = WPCPM_Mentor_Checker_Runner::application_of( $row['record_id'] );
				$url  = $id > 0 && class_exists( 'WPCPM_Administrators_Dashboard' ) && WPCPM_Administrators_Dashboard::is_view( 'mentor-applications' ) ? WPCPM_Mentor_Applications_View::one_url( $id ) : '';

				return '' === $url ? $name : '<a href="' . esc_url( $url ) . '">' . $name . '</a>';
			case 'profile':
				if ( '' === $row['username'] ) {
					return WPCPM_UI::breakable( (string) $row['profile'] );
				}

				return '<a href="' . esc_url( 'https://profiles.wordpress.org/' . $row['username'] . '/' ) . '">' . WPCPM_UI::breakable( '@' . $row['username'] ) . '</a>';
			case 'course':
				return (int) $row['timestamp'] > 0 ? WPCPM_UI::whole( WPCPM_Dates::day( (int) $row['timestamp'] ) ) : '';
			case 'status':
				return esc_html( (string) $row['status'] );
		}

		if ( self::DONE === $list ) {
			return esc_html( '' !== $row['now'] ? $row['now'] : (string) $row['action_note'] );
		}

		if ( self::READY === $list ) {
			return 'failed' === $row['action'] ? WPCPM_UI::tag( __( 'Not made a mentor', 'wpcredits-program-manager' ), 'red' ) . ' ' . esc_html( (string) $row['action_note'] ) : esc_html__( 'Ready', 'wpcredits-program-manager' );
		}

		return esc_html( 'failed' === $row['action'] && '' !== $row['action_note'] ? (string) $row['action_note'] : (string) $row['message'] );
	}

	/**
	 * A row's name.
	 *
	 * @param array $row The row.
	 * @return string
	 */
	private static function name_of( array $row ): string {
		return '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : __( '(unnamed)', 'wpcredits-program-manager' );
	}

	/**
	 * The paging line of one list, whose links keep where the others stand and land on the list.
	 *
	 * @param string $list  One of the lists.
	 * @param array  $state Its state.
	 * @param array  $page  Its page.
	 * @param array  $args  Every list's address arguments, by list.
	 * @return string Escaped markup.
	 */
	private static function paging( string $list, array $state, array $page, array $args ): string {
		$labels  = array(
			self::READY  => __( 'Ready, pages', 'wpcredits-program-manager' ),
			self::NOT    => __( 'Not ready, pages', 'wpcredits-program-manager' ),
			self::UNREAD => __( 'Could not be read, pages', 'wpcredits-program-manager' ),
			self::DONE   => __( 'Already dealt with, pages', 'wpcredits-program-manager' ),
		);
		$address = static function ( array $own ) use ( $list, $args ): string {
			return WPCPM_List_State::address( self::url(), array_merge( ...array_values( array( $list => $own ) + $args ) ) ) . '#wpcpm-checker-' . $list;
		};

		return WPCPM_List_State::paging( $labels[ $list ], $state, $page, $address );
	}

	/**
	 * The one small control at the page's end, once a run is kept: it empties the lists.
	 */
	private static function render_end(): void {
		$action = 'wpcpm_checker_clear_results';
		$button = WPCPM_UI::button(
			array(
				'label' => __( 'Clear the results', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
			)
		);

		echo '<form class="wpcpm-checker-end" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::carried( $action ) . WPCPM_UI::actions( array( $button ), __( 'Empties the lists on this page. No application changes.', 'wpcredits-program-manager' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in carried() and in the parts.
	}

	/**
	 * What a form of the page posts: its action, its own nonce, and the way back with where the lists stood.
	 *
	 * @param string $action The action, which is its nonce's too.
	 * @param array  $args   The lists' address arguments.
	 * @return string Escaped markup.
	 */
	private static function carried( string $action, array $args = array() ): string {
		ob_start();
		WPCPM_Return::view_field( self::VIEW, '', '', $args );

		return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />' . WPCPM_UI::nonce( $action, '_wpnonce', false ) . (string) ob_get_clean();
	}
}
