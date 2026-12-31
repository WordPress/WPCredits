<?php
/**
 * The Overview, the program's home in wp-admin.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page the WPCredits Program menu opens: what waits for a decision, when each sync last ran and
 * runs next, whether each tool can run, and the way to Settings, a card each.
 *
 * It reads and it links, and it posts nothing: every decision has one home, the Administrator
 * Dashboard, so each count here opens where its queue is listed (`targets()`), and one link under
 * the counts opens the dashboard. The counts are the dashboard's own,
 * `WPCPM_Administrators_Cards::counts()` over its `collect()`, so a number here and the attention
 * strip's number there cannot disagree; the syncs are what the same read's `health()` says of them,
 * and each tool says what it says on the Tools screen.
 *
 * `WPCPM_Admin` registers the page and checks the capability before it calls `render()`.
 */
final class WPCPM_Overview {

	/** The Syncs card's id, which the waiting list's count of the syncs that need a look opens. */
	const SYNCS_ANCHOR = 'wpcpm-syncs';

	/**
	 * Draw the screen: its heading and what it holds, the warning while Airtable is not connected,
	 * then the four cards. Once the site keeps the records nothing needs the connection, so there is
	 * no warning.
	 *
	 * The cards class reads every dataset once, and the syncs come with the rest (`collect()` holds
	 * `health()`), so the cards and the syncs are read once.
	 */
	public static function render() {
		$data = WPCPM_Administrators_Cards::collect();

		// Titled as the menu titles the page: the plugin is WPCredits Program on the menu, and each
		// screen under it carries its own name.
		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html__( 'Overview', 'wpcredits-program-manager' ) . '</h1>';
		// Once the site keeps both records no run on this screen syncs with anything (`render_syncs()`).
		echo '<p class="wpcpm-lede">' . ( self::on_site() ? esc_html__( 'What waits for a decision, when each scheduled task last ran and runs next, whether each tool can run, and the way to Settings.', 'wpcredits-program-manager' ) : esc_html__( 'What waits for a decision, when each sync last ran and runs next, whether each tool can run, and the way to Settings.', 'wpcredits-program-manager' ) ) . '</p>';

		if ( ! self::on_site() && ! WPCPM_Settings::is_connected() ) {
			printf(
				'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html( self::connection( false ) ),
				esc_url( WPCPM_Settings_Screen::settings_url() ),
				esc_html__( 'Add a Personal Access Token', 'wpcredits-program-manager' )
			);
		}

		self::render_waiting( WPCPM_Administrators_Cards::counts( $data ) );
		// A row for each sync that still runs: the students' and the mentors' are out of sight once the site keeps
		// their record, as on the dashboard's card (`WPCPM_Administrators_Cards::syncs_in_sight()`).
		self::render_syncs( WPCPM_Administrators_Cards::syncs_in_sight( isset( $data['health']['syncs'] ) ? (array) $data['health']['syncs'] : array() ) );
		self::render_tools( WPCPM_Tools::listed() );
		self::render_settings();

		echo '</div>';
	}

	/**
	 * Where each count on the waiting list opens: the attention strip's tile key => the address of
	 * the wp-admin screen that lists the tile's queue, keyed in the order `counts()` builds the
	 * tiles, which is the order the strip draws them in.
	 *
	 * The institutions' counts open the Institutions screen at the tab for each, named even where
	 * it is the queue the screen opens on, so each address says where it goes: the applications,
	 * the agreements and the requests from institutions at Waiting for review, the semester reports to review
	 * and to draft at Semester reports, and the locked accounts at Accounts. The students waiting to graduate open the
	 * Students screen filtered by their status (1.123.93), as their card on the Administrator Dashboard does. The sponsors' counts
	 * open the Sponsors screen the same way: the applications, the sponsor posts, the events and the
	 * signed agreements at Waiting for review, each at the card there that lists it, the events' at
	 * the id the Administrator Dashboard's Events card links to as well; the reports to finish at
	 * Reports; and the offers running low at Offers and codes. Once that screen has moved, each opens its card on the
	 * Administrator Dashboard, the offers running low their page, Offers and codes. The mentor applications open the
	 * Mentors screen at Waiting for review (1.122.31). The duplicated students open the Student
	 * Duplicate Finder. No one screen holds the four syncs, so the syncs that need a look
	 * open this page's own Syncs card, which lists each sync with the way to its screen. The institutions' counts
	 * open the Administrator Dashboard once their screen has moved there, and wp-admin until then.
	 *
	 * One map, so pointing a count at another screen, or at a tab of one, is an edit here and
	 * nowhere else. Every tile `counts()` can return has a place in it and every place is a tile's,
	 * which bin/test-overview.php holds the two lists to; a tile it does not place is still listed,
	 * unlinked.
	 *
	 * @return array<string, string> Tile key => full address, not escaped.
	 */
	public static function targets() {
		$map = array(
			// The Institutions screen's tabs, or once that screen has moved, each count's own card on the dashboard.
			'applications'         => WPCPM_Admin_Redirects::institutions( 'queue', array(), 'applications' ),
			'agreements'           => WPCPM_Admin_Redirects::institutions( 'queue', array(), 'agreements' ),
			'reports'              => WPCPM_Admin_Redirects::institutions( 'reports', array(), 'reports' ),
			'requests'             => WPCPM_Admin_Redirects::institutions( 'queue', array(), 'requests' ),
			'graduation'           => WPCPM_Admin_Redirects::students( '', array( 'wpcpm_student_status' => WPCPM_Program::STATUS_PENDING ) ),
			'mentor_applications'  => WPCPM_Admin_Redirects::mentors( 'queue' ),
			// Each at its own card, on the Sponsors screen's queue tab or, once that screen has moved, on the dashboard:
			// the card has the same id in both places.
			'sponsor_applications' => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-applications', 'wpcpm-sponsor-applications' ),
			'sponsor_posts'        => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-posts', 'wpcpm-sponsor-posts' ),
			'sponsor_offers'       => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-offers-review', 'wpcpm-sponsor-offers-review' ),
			'sponsor_events'       => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-events', 'wpcpm-sponsor-events' ),
			'sponsor_agreements'   => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-agreements', 'wpcpm-sponsor-agreements' ),
			'sponsor_reports'      => WPCPM_Admin_Redirects::sponsors( 'reports', array(), 'sponsor-reports' ),
			'offers_low'           => WPCPM_Admin_Redirects::sponsors( 'offers', array(), 'offers-low' ),
			'duplicates'           => admin_url( 'admin.php?page=wpcpm-tool-duplicate-finder' ),
			// The Overview is the menu's top entry, so this is the page the count is printed on.
			'syncs'                => admin_url( 'admin.php?page=' . WPCPM_Admin::MENU_SLUG ) . '#' . self::SYNCS_ANCHOR,
			// Institution members, whose write path the roster's refusal ceiling locked for the day.
			'locked'               => WPCPM_Admin_Redirects::institutions( 'accounts', array(), 'health' ),
		);

		// Once the site keeps the record, the students waiting for a decision join the map after the requests, and the
		// students waiting to graduate open the Students view of the dashboard at its Pending graduation filter; with
		// the setting off the map is what it was.
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$students = (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_STUDENTS );

			if ( '' !== $students ) {
				$map['graduation'] = add_query_arg( 'wpcpm_students_show', 'pending', $students );
			}

			$head = array_slice( $map, 0, array_search( 'graduation', array_keys( $map ), true ), true );
			$map  = $head + array( 'enrollments' => '' !== $students ? add_query_arg( 'wpcpm_students_show', 'registered', $students ) : '' ) + array_slice( $map, count( $head ), null, true );
		}

		return $map;
	}

	/**
	 * Waiting for a decision: each tile with something in it, in the strip's order, as a link to
	 * where its queue is listed (`targets()`); then the way to the Administrator Dashboard, where the
	 * decisions are made.
	 *
	 * Each link reads as the Administrator Dashboard's strip reads its tile: the tile's number
	 * first, in a `count` span of its own so the stylesheet sets it apart, then its label. A tile
	 * that counts two carries the first count as its number and says the second in its label, so it
	 * reads as one line only with the number in front:
	 * "2 Collaboration Agreements to review, 1 overdue". Every other tile reads the same way,
	 * "1 Locked accounts", so a count reads one way on the Overview and on the strip. The number is
	 * printed as the strip prints it: in the words a tile carries for it, a sponsor posts or
	 * agreements count as `WPCPM_Sponsors::queue_count()` prints it, or as it stands.
	 *
	 * Only the tiles whose number is above zero, as the strip draws no tile at zero, so the list is
	 * what there is to do. With nothing waiting, the card says so in the words the dashboards keep
	 * for a program manager with nothing waiting (`WPCPM_Dashboards::empty_sentence()`).
	 *
	 * @param array $counts What `WPCPM_Administrators_Cards::counts()` returned: `label`, `n` and
	 *                      `card`, and `shown` on the sponsor posts and agreements, keyed in the
	 *                      strip's order.
	 */
	public static function render_waiting( array $counts ) {
		$targets = self::targets();
		$waiting = array_filter(
			$counts,
			static function ( $tile ) {
				return isset( $tile['n'] ) && (int) $tile['n'] > 0;
			}
		);

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Waiting for a decision', 'wpcredits-program-manager' ) . '</h2>';

		if ( empty( $waiting ) ) {
			echo '<p>' . esc_html( WPCPM_Dashboards::empty_sentence( WPCPM_Administrators_Dashboard::MODULE ) ) . '</p>';
		} else {
			echo '<ul class="wpcpm-list wpcpm-waiting">';

			foreach ( $waiting as $key => $tile ) {
				$count = isset( $tile['shown'] ) ? (string) $tile['shown'] : number_format_i18n( (int) $tile['n'] );

				if ( isset( $targets[ $key ] ) && '' !== (string) $targets[ $key ] ) {
					printf(
						'<li><a href="%1$s"><span class="count">%2$s</span> <span class="wpcpm-waiting__label">%3$s</span></a></li>',
						esc_url( $targets[ $key ] ),
						esc_html( $count ),
						esc_html( $tile['label'] )
					);

					continue;
				}

				printf(
					'<li><span class="count">%1$s</span> <span class="wpcpm-waiting__label">%2$s</span></li>',
					esc_html( $count ),
					esc_html( $tile['label'] )
				);
			}

			echo '</ul>';
		}

		$page = WPCPM_Administrators_Dashboard::page_url();

		if ( '' !== $page ) {
			printf(
				'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
				esc_url( $page ),
				esc_html__( 'Decide on the Administrator Dashboard', 'wpcredits-program-manager' )
			);
		} else {
			// The dashboard class's sentence, which the Administrators screen prints too.
			echo '<p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Syncs: a row for each audience's sync, its name opening the screen the sync is run from, then
	 * when it last ran and when it runs next, each in the site's date and time; and the outcome
	 * figures' weekly read (1.122.24), its name opening the Connection tab of Settings while Airtable
	 * keeps the record. A row that names no screen prints its name alone, with no link.
	 *
	 * A sync running now says so in place of its next run, since that run is the one under way, and
	 * the screen its name opens follows it. The students and mentors syncs, once the site keeps the
	 * record (`retired`), are not handed to this card (`render()`); one handed to it says there that it is not used, in the words of the dashboard's card. A row that carries a note, which only the outcome figures'
	 * row does, prints it on a line of its own under the last run: why the last attempt was held or
	 * failed, or that it waits for the public dashboard's build. The other rows are drawn as before.
	 *
	 * The card carries its id (`SYNCS_ANCHOR`), since no one screen holds all four syncs and the
	 * waiting list's count of those that need a look opens this card (`targets()`).
	 *
	 * @param array $syncs What `WPCPM_Administrators_Cards::health()` returns as `syncs`: each one's
	 *                     `label`, `progress`, `last`, `next`, `screen` and `retired`, and the
	 *                     outcome figures' `note`.
	 */
	public static function render_syncs( array $syncs ) {
		// Once the site keeps both records the one run of an audience left reads the site's own list: it is the
		// Institutions check (`WPCPM_Administrators_Cards::site_keeps_all()`), and the card lists scheduled tasks.
		$tasks = self::on_site();

		printf( '<div class="wpcpm-card" id="%s">', esc_attr( self::SYNCS_ANCHOR ) );
		echo '<h2>' . ( $tasks ? esc_html__( 'Scheduled tasks', 'wpcredits-program-manager' ) : esc_html__( 'Syncs', 'wpcredits-program-manager' ) ) . '</h2>';
		echo '<table class="widefat striped wpcpm-list"><thead><tr>';
		printf( '<th scope="col">%s</th>', $tasks ? esc_html__( 'Task', 'wpcredits-program-manager' ) : esc_html__( 'Sync', 'wpcredits-program-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Last run', 'wpcredits-program-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Next run', 'wpcredits-program-manager' ) );
		echo '</tr></thead><tbody>';

		foreach ( $syncs as $sync ) {
			$progress = isset( $sync['progress'] ) && is_array( $sync['progress'] ) ? $sync['progress'] : array();

			if ( ! empty( $sync['retired'] ) ) {
				$next = __( 'Not used: the site keeps the record', 'wpcredits-program-manager' );
			} elseif ( ! empty( $progress['running'] ) ) {
				$next = __( 'Running now', 'wpcredits-program-manager' );
			} elseif ( empty( $sync['next'] ) ) {
				$next = __( 'Not scheduled', 'wpcredits-program-manager' );
			} else {
				$next = self::when( (int) $sync['next'] );
			}

			$screen = isset( $sync['screen'] ) ? (string) $sync['screen'] : '';

			printf(
				'<tr><th scope="row">%1$s</th><td>%2$s%4$s</td><td>%3$s</td></tr>',
				// A row that names no screen prints its name alone: a link would lead nowhere.
				'' === $screen ? esc_html( $sync['label'] ) : '<a href="' . esc_url( $screen ) . '">' . esc_html( $sync['label'] ) . '</a>',
				esc_html( empty( $sync['last'] ) ? __( 'Never', 'wpcredits-program-manager' ) : self::when( (int) $sync['last'] ) ),
				esc_html( $next ),
				empty( $sync['note'] ) ? '' : '<br /><span class="description">' . esc_html( (string) $sync['note'] ) . '</span>'
			);
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Tools: a row for each tool, its name opening its screen, then its status line as the Tools
	 * screen's card prints it, the warning for a tool that cannot run included
	 * (`WPCPM_Admin::render_tool_status()`), or Ready for a tool with nothing to report.
	 *
	 * @param WPCPM_Tool[] $tools The tools the menu lists, in its order.
	 */
	public static function render_tools( array $tools ) {
		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Tools', 'wpcredits-program-manager' ) . '</h2>';

		if ( empty( $tools ) ) {
			echo '<p>' . esc_html__( 'No tools are registered.', 'wpcredits-program-manager' ) . '</p>';
			echo '</div>';

			return;
		}

		echo '<table class="widefat striped wpcpm-list"><thead><tr>';
		printf( '<th scope="col">%s</th>', esc_html__( 'Name', 'wpcredits-program-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Status', 'wpcredits-program-manager' ) );
		echo '</tr></thead><tbody>';

		foreach ( $tools as $tool ) {
			$status = $tool->status_line();

			printf(
				'<tr><th scope="row"><a href="%1$s">%2$s</a></th><td>',
				esc_url( $tool->admin_url() ),
				esc_html( $tool->label() )
			);

			// An empty line is a ready tool with nothing to report (`WPCPM_Tool::status_line()`).
			if ( '' === $status ) {
				echo esc_html__( 'Ready', 'wpcredits-program-manager' );
			} else {
				WPCPM_Admin::render_tool_status( $tool, $status );
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Settings: whether Airtable is connected, and the way to the settings: the program's are a page of the
	 * Administrator Dashboard, and what stays in wp-admin has a button of its own. Until that dashboard has a page
	 * they are all on one screen, with one button.
	 */
	public static function render_settings() {
		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Settings', 'wpcredits-program-manager' ) . '</h2>';
		echo '<p>' . esc_html( self::connection( WPCPM_Settings::is_connected() ) ) . '</p>';
		$ways = array( WPCPM_Settings_Screen::settings_url() => __( 'Open Settings', 'wpcredits-program-manager' ) );

		if ( WPCPM_Settings_View::on_dashboard() ) {
			$ways = array(
				WPCPM_Settings_View::url()            => __( 'Open Settings', 'wpcredits-program-manager' ),
				WPCPM_Settings_Screen::settings_url() => __( 'Security, mail, advanced', 'wpcredits-program-manager' ),
			);
		}

		echo '<p>';

		foreach ( $ways as $address => $label ) {
			printf( '<a class="button" href="%1$s">%2$s</a> ', esc_url( $address ), esc_html( $label ) );
		}

		echo '</p>';
		echo '</div>';
	}

	/**
	 * Whether the site keeps the record of students and mentors and that of institutions.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site();
	}

	/**
	 * Whether Airtable is connected, as the screen says it: in the Settings card either way, and in
	 * the warning above the cards while it is not. Once the site keeps the records, the card says that
	 * instead, and there is no warning (`render()`).
	 *
	 * @param bool $connected Whether it is.
	 * @return string
	 */
	private static function connection( $connected ) {
		if ( self::on_site() ) {
			return __( 'The site works from its own records of students, mentors and institutions.', 'wpcredits-program-manager' );
		}

		return $connected
			? __( 'Airtable is connected.', 'wpcredits-program-manager' )
			: __( 'Airtable is not connected yet.', 'wpcredits-program-manager' );
	}

	/**
	 * A date and time in the site's own formats, as the Administrator Dashboard's Syncs and health
	 * card prints a run.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private static function when( $timestamp ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}
}
