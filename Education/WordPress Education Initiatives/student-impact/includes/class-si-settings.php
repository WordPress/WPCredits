<?php
/**
 * Admin settings screen: how many people to show, manual sync, and status.
 *
 * @package Student_Impact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SI_Settings {

	/** @var SI_Settings|null */
	private static $instance = null;

	const PAGE  = 'student-impact';
	const GROUP = 'si_settings_group';
	const NONCE = 'si_sync_now';

	/**
	 * Singleton.
	 *
	 * @return SI_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_si_sync_now', array( $this, 'handle_sync_now' ) );
	}

	/**
	 * Add a top-level dashboard menu item.
	 */
	public function add_page() {
		add_menu_page(
			__( 'Student Impact', 'student-impact' ),
			__( 'Student Impact', 'student-impact' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' ),
			'dashicons-awards',
			30
		);
	}

	/**
	 * Register the settings + sanitizer.
	 */
	public function register() {
		register_setting(
			self::GROUP,
			SI_OPT_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
	}

	/**
	 * Sanitize the one setting: how many people the showcase lists, 1 to 50.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$out = si_default_settings();
		if ( is_array( $input ) && isset( $input['count'] ) ) {
			$out['count'] = max( 1, min( 50, (int) $input['count'] ) );
		}
		return $out;
	}

	/**
	 * Handle the "Sync now" POST.
	 */
	public function handle_sync_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'student-impact' ) );
		}
		check_admin_referer( self::NONCE );

		if ( null === si_site_graduates() ) {
			$this->redirect_back( 'nolist' );
		}

		SI_Sync::start();
		$this->redirect_back( 'started' );
	}

	/**
	 * Redirect back to the settings page with a status flag.
	 *
	 * @param string $flag Status flag.
	 */
	private function redirect_back( $flag ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'si' => $flag ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = si_get_settings();
		$agreed    = si_agreed_graduates();
		$shown     = count( SI_Render::shown( $agreed ) );
		$last_sync = (int) get_option( SI_OPT_LASTSYNC, 0 );
		$last_err  = get_option( SI_OPT_LASTERR, '' );
		$running   = SI_Sync::is_running();
		$flag      = isset( $_GET['si'] ) ? sanitize_key( wp_unslash( $_GET['si'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Student Impact', 'student-impact' ); ?></h1>

			<?php if ( 'started' === $flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Sync started in the background. This page auto-refreshes while it runs.', 'student-impact' ); ?></p></div>
			<?php elseif ( 'nolist' === $flag ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The WPCredits Program Manager gives no list of graduates. Check that the plugin is active and that the site keeps the student records, then try again.', 'student-impact' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $last_err ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Last sync error:', 'student-impact' ); ?></strong> <?php echo esc_html( $last_err ); ?></p></div>
			<?php endif; ?>

			<div class="si-admin-status card" style="max-width:none;padding:12px 16px;">
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Status:', 'student-impact' ); ?></strong>
					<?php
					if ( $running ) {
						echo '<span style="color:#b26200;">● ' . esc_html( SI_Sync::progress_label() ) . '</span>';
					} else {
						echo '<span style="color:#1a7f37;">● ' . esc_html__( 'Idle', 'student-impact' ) . '</span>';
					}
					?>
				</p>
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Graduates who agreed to be shown:', 'student-impact' ); ?></strong>
					<?php
					if ( null === $agreed ) {
						esc_html_e( 'not known. The WPCredits Program Manager on this site does not say, so nobody is shown.', 'student-impact' );
					} else {
						echo esc_html( number_format_i18n( $agreed['count'] ) );
					}
					?>
				</p>
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Cards the showcase can show:', 'student-impact' ); ?></strong>
					<?php echo esc_html( number_format_i18n( $shown ) ); ?>
				</p>
				<p class="description" style="margin:.2em 0;"><?php esc_html_e( 'A block or shortcode with a smaller number of its own shows fewer.', 'student-impact' ); ?></p>
				<p class="description" style="margin:.2em 0;"><?php esc_html_e( 'Graduates choose this themselves, on their Student Report Card, under My profile.', 'student-impact' ); ?></p>
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Last synced:', 'student-impact' ); ?></strong>
					<?php
					if ( $last_sync > 0 ) {
						echo esc_html( sprintf( /* translators: %s: human time diff. */ __( '%s ago', 'student-impact' ), human_time_diff( $last_sync ) ) );
						echo ' (' . esc_html( wp_date( 'Y-m-d H:i', $last_sync ) ) . ')';
					} else {
						esc_html_e( 'Never', 'student-impact' );
					}
					?>
				</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px;">
					<input type="hidden" name="action" value="si_sync_now" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<?php submit_button( $running ? __( 'Sync running…', 'student-impact' ) : __( 'Sync now', 'student-impact' ), 'primary', 'submit', false, $running ? array( 'disabled' => 'disabled' ) : array() ); ?>
				</form>
			</div>

			<form method="post" action="options.php" style="margin-top:20px;">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="si_count"><?php esc_html_e( 'Show at most this many graduates', 'student-impact' ); ?></label></th>
						<td><input type="number" id="si_count" name="<?php echo esc_attr( SI_OPT_SETTINGS ); ?>[count]" value="<?php echo esc_attr( $settings['count'] ); ?>" min="1" max="50" class="small-text" /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'student-impact' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'How to display it', 'student-impact' ); ?></h2>
			<p><strong><?php esc_html_e( 'Student Stories', 'student-impact' ); ?></strong> - <?php esc_html_e( 'the ranked showcase. Insert the "Student Stories" block, or use:', 'student-impact' ); ?></p>
			<p><code>[student_impact columns="3" filters="yes" title="Student impact"]</code></p>
			<p class="description"><?php esc_html_e( 'Visitors can filter the showcase by contribution area (Polyglots, Support, …). Set filters="no" to hide the filter bar, and count="12" to show fewer graduates than the settings allow.', 'student-impact' ); ?></p>
			<p style="margin-top:1em;"><strong><?php esc_html_e( 'Graduate Stats', 'student-impact' ); ?></strong> - <?php esc_html_e( 'totals across all graduates. Insert the "Graduate Stats" block, or use:', 'student-impact' ); ?></p>
			<p><code>[student_impact_stats title="Graduate impact" layout="grid"]</code></p>
			<p class="description"><?php esc_html_e( 'Use layout="inline" for a compact horizontal strip suited to headers or footers.', 'student-impact' ); ?></p>

			<h2><?php esc_html_e( 'How students are selected and ranked', 'student-impact' ); ?></h2>
			<details class="si-help" style="max-width:820px;">
				<summary style="cursor:pointer;font-weight:600;padding:.4em 0;"><?php esc_html_e( 'Show the rules', 'student-impact' ); ?></summary>

				<h3 style="margin-bottom:.3em;"><?php esc_html_e( 'Who qualifies', 'student-impact' ); ?></h3>
				<p><?php esc_html_e( 'A graduate is shown only if all of these are true:', 'student-impact' ); ?></p>
				<ol style="margin:0 0 .5em 1.5em;">
					<li><?php esc_html_e( 'They graduated: one of their enrollments on this site is at Graduated.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'They agreed to be shown, on their Student Report Card.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'The WordPress.org username they agreed to be shown under is still on their enrollment, and on nobody else\'s.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'A sync has read their WordPress.org profile.', 'student-impact' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'All other graduates are left out of the showcase, but are still counted in the Graduate Stats totals.', 'student-impact' ); ?></p>

				<h3 style="margin-bottom:.3em;"><?php esc_html_e( 'Which data comes from where', 'student-impact' ); ?></h3>
				<ul style="margin:0 0 .5em 1.5em;list-style:disc;">
					<li><?php esc_html_e( 'Name, WordPress.org username and contribution team: the student’s enrollment on this site. The WPCredits Program Manager gives the list.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'Recent impact score, Contributions, high-impact count - read from the “Recent impact” panel of the student’s profiles.wordpress.org page (last 12 months), and the “active” flag from the same panel (last 90 days). Impact is WordPress’s own weighted score: high-impact work (commits, releases, approved translations, props) counts 3× routine activity.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'Avatar - Gravatar on the WordPress.org profile.', 'student-impact' ); ?></li>
				</ul>

				<h3 style="margin-bottom:.3em;"><?php esc_html_e( 'How they are ranked', 'student-impact' ); ?></h3>
				<p><?php esc_html_e( 'A composite score, each signal scaled against the top value of all graduates:', 'student-impact' ); ?></p>
				<ul style="margin:0 0 .5em 1.5em;list-style:disc;">
					<li><?php esc_html_e( 'Recent impact: 50%', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'Contributions: 50%', 'student-impact' ); ?></li>
				</ul>
				<p class="description"><?php esc_html_e( 'Ties break by impact, then contributions. Hours are not read, ranked or shown. The highest scores are shown, up to the number set above, ranked #1 downward.', 'student-impact' ); ?></p>

				<h3 style="margin-bottom:.3em;"><?php esc_html_e( 'Card labels', 'student-impact' ); ?></h3>
				<ul style="margin:0 0 .5em 1.5em;list-style:disc;">
					<li><?php esc_html_e( 'Rank (#1 to #3 sit on a tinted card).', 'student-impact' ); ?></li>
					<li><?php esc_html_e( '“Active now” - made at least 1 contribution in the last 90 days.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( '“N high-impact” - high-impact contributions in the last 12 months.', 'student-impact' ); ?></li>
					<li><?php esc_html_e( 'Team badge - the student’s main contribution area (also the filter groups).', 'student-impact' ); ?></li>
				</ul>
				<p class="description"><?php esc_html_e( 'A sync runs every Monday and when you press “Sync now”. A graduate who takes the yes back, or is no longer at Graduated, is gone the next time the page is drawn. Visitors can still see an older copy of the page for a few minutes. Graduate Stats takes the program figures (graduates to date, first contributions, teams, plans to keep contributing) from the WPCredits Program Manager.', 'student-impact' ); ?></p>
			</details>
		</div>

		<?php if ( $running ) : ?>
			<script>setTimeout(function(){ location.href = <?php echo wp_json_encode( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>; }, 5000);</script>
		<?php endif; ?>
		<?php
	}
}
