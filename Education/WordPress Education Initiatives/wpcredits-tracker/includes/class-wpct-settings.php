<?php
/**
 * Admin settings screen: Airtable credentials, manual sync, and status.
 * Mirrors ESS_Settings in the sibling education-student-stories plugin.
 *
 * @package WPCredits_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WPCredits-Tracker admin screen: the Airtable token, the sponsors feed address, the
 * students' quotes, and the manual sync.
 */
class WPCT_Settings {

	/**
	 * The one instance, made on first use.
	 *
	 * @var WPCT_Settings|null
	 */
	private static $instance = null;

	const PAGE  = 'wpcredits-tracker';
	const GROUP = 'wpct_settings_group';
	const NONCE = 'wpct_sync_now';

	/**
	 * Singleton.
	 *
	 * @return WPCT_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook the admin menu, the settings registration and the "Sync now" handler.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_wpct_sync_now', array( $this, 'handle_sync_now' ) );
	}

	/**
	 * Add the top-level dashboard menu item.
	 */
	public function add_page() {
		add_menu_page(
			__( 'WPCredits-Tracker', 'wpcredits-tracker' ),
			__( 'WPCredits-Tracker', 'wpcredits-tracker' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' ),
			'dashicons-chart-area',
			31
		);
	}

	/**
	 * Register the settings + sanitizer.
	 */
	public function register() {
		register_setting(
			self::GROUP,
			WPCT_OPT_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
		// The students' quotes, saved by the same form.
		register_setting(
			self::GROUP,
			WPCT_Voices::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPCT_Voices', 'sanitize' ),
			)
		);
	}

	/**
	 * Sanitize + preserve the stored PAT when the field is left blank/masked.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$current = wpct_get_settings();
		$out     = wpct_default_settings();

		$out['base_id'] = isset( $input['base_id'] ) ? sanitize_text_field( $input['base_id'] ) : $out['base_id'];

		$pat = isset( $input['airtable_pat'] ) ? trim( $input['airtable_pat'] ) : '';
		if ( '' !== $pat && false === strpos( $pat, '•' ) ) {
			$out['airtable_pat'] = $pat;
		} else {
			$out['airtable_pat'] = $current['airtable_pat'];
		}

		// An empty value means the default (the live WordPress Education Dashboard feed);
		// WPCT_Feed::url() applies that fallback, so it is not duplicated here. A value that
		// fails the one rule url() reads by (WPCT_Feed::is_acceptable()) is refused here too,
		// at save time, so the admin sees why instead of it being silently replaced by the
		// default at sync time.
		$feed_url = isset( $input['feed_url'] ) ? esc_url_raw( trim( (string) $input['feed_url'] ) ) : '';
		if ( '' !== $feed_url && ! WPCT_Feed::is_acceptable( $feed_url ) ) {
			add_settings_error( WPCT_OPT_SETTINGS, 'wpct_feed_url', __( 'The sponsors feed address must start with https://. The default is kept.', 'wpcredits-tracker' ) );
			$feed_url = isset( $current['feed_url'] ) ? $current['feed_url'] : '';
		}
		$out['feed_url'] = $feed_url;

		return $out;
	}

	/**
	 * Handle the "Sync now" POST.
	 */
	public function handle_sync_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wpcredits-tracker' ) );
		}
		check_admin_referer( self::NONCE );

		if ( '' === wpct_airtable_token() ) {
			$this->redirect_back( 'notoken' );
		}

		WPCT_Sync::start();
		$this->redirect_back( 'started' );
	}

	/**
	 * Redirect back to the settings page with a status flag.
	 *
	 * @param string $flag Status flag.
	 */
	private function redirect_back( $flag ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE,
					'ecd'  => $flag,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = wpct_get_settings();
		$data      = get_option( WPCT_OPT_DATA, array() );
		$last_sync = (int) get_option( WPCT_OPT_LASTSYNC, 0 );
		$last_err  = get_option( WPCT_OPT_LASTERR, '' );
		$profiles  = get_option( WPCT_OPT_PROFILES, array() );
		$running   = WPCT_Sync::is_running();
		$flag      = isset( $_GET['ecd'] ) ? sanitize_key( wp_unslash( $_GET['ecd'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$g        = is_array( $data ) && isset( $data['global'] ) ? $data['global'] : array();
		$pat_mask = $settings['airtable_pat'] ? str_repeat( '•', 8 ) . substr( $settings['airtable_pat'], -4 ) : '';
		$next     = wp_next_scheduled( WPCT_CRON_WEEKLY );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WPCredits-Tracker', 'wpcredits-tracker' ); ?></h1>

			<?php
			// This is a top-level menu page, not a Settings submenu, so WordPress does not print
			// settings errors for it automatically; without this call sanitize()'s rejection
			// notice (and the "feed_url" one specifically) is recorded but never shown.
			settings_errors( WPCT_OPT_SETTINGS );
			?>

			<?php if ( 'started' === $flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Sync started in the background. This page auto-refreshes while it runs.', 'wpcredits-tracker' ); ?></p></div>
			<?php elseif ( 'notoken' === $flag ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Add your Airtable Personal Access Token first, then run a sync.', 'wpcredits-tracker' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $last_err ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Last sync error:', 'wpcredits-tracker' ); ?></strong> <?php echo esc_html( $last_err ); ?></p></div>
			<?php endif; ?>

			<div class="card" style="max-width:none;padding:12px 16px;">
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Status:', 'wpcredits-tracker' ); ?></strong>
					<?php
					if ( $running ) {
						echo '<span style="color:#b26200;">● ' . esc_html( WPCT_Sync::progress_label() ) . '</span>';
					} else {
						echo '<span style="color:#1a7f37;">● ' . esc_html__( 'Idle', 'wpcredits-tracker' ) . '</span>';
					}
					?>
				</p>
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Current data:', 'wpcredits-tracker' ); ?></strong>
					<?php
					if ( $g ) {
						echo esc_html(
							sprintf(
								/* translators: 1: active students, 2: graduates. */
								__( '%1$d active students, %2$d graduates', 'wpcredits-tracker' ),
								isset( $g['activeStudents'] ) ? (int) $g['activeStudents'] : 0,
								isset( $g['graduates'] ) ? (int) $g['graduates'] : 0
							)
						);
					} else {
						esc_html_e( 'No data yet', 'wpcredits-tracker' );
					}
					?>
				</p>
				<?php if ( is_array( $profiles ) && ! empty( $profiles['read'] ) ) : ?>
					<p style="margin:.2em 0;">
						<strong><?php esc_html_e( 'Translation activity:', 'wpcredits-tracker' ); ?></strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: translation strings, 2: profiles read, 3: profiles with translation activity. */
								__( '%1$s strings from %2$s profiles, %3$s of them with translation activity', 'wpcredits-tracker' ),
								number_format_i18n( isset( $data['translationTotals']['total'] ) ? (int) $data['translationTotals']['total'] : 0 ),
								number_format_i18n( (int) $profiles['read'] ),
								number_format_i18n( isset( $profiles['withStrings'] ) ? (int) $profiles['withStrings'] : 0 )
							)
						);
						?>
					</p>
					<?php foreach ( WPCT_Sync::profile_warnings( $profiles ) as $warning ) : ?>
						<div class="notice notice-warning inline"><p><?php echo esc_html( $warning ); ?></p></div>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php if ( ! empty( $g['unknownStatuses'] ) && is_array( $g['unknownStatuses'] ) ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php
						$unknown = array();
						foreach ( $g['unknownStatuses'] as $status_name => $status_count ) {
							$unknown[] = $status_name . ' (' . (int) $status_count . ')';
						}
						echo esc_html(
							sprintf(
								/* translators: %s: a list of status names, each with the number of students. */
								__( 'Counted as in the program, though this version does not know the status: %s. A new track needs nothing more. If one of these is an outcome and not a track, its students should not count: add it with the wpct_non_participant_statuses filter.', 'wpcredits-tracker' ),
								implode( '; ', $unknown )
							)
						);
						?>
					</p></div>
				<?php endif; ?>
				<?php if ( ! empty( $g['mapSkipped'] ) && is_array( $g['mapSkipped'] ) ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: a list of places, each "City, Country". */
								__( 'Not on the partner map, because the plugin has no coordinates for the place or the record names no city: %s. Fix the city on the institution\'s record, or add the place to data/city-coords.json (or the wpct_city_coords filter).', 'wpcredits-tracker' ),
								implode( '; ', array_map( 'strval', $g['mapSkipped'] ) )
							)
						);
						?>
					</p></div>
				<?php endif; ?>
				<p style="margin:.2em 0;">
					<strong><?php esc_html_e( 'Last synced:', 'wpcredits-tracker' ); ?></strong>
					<?php
					if ( $last_sync > 0 ) {
						echo esc_html( sprintf( /* translators: %s: human time diff. */ __( '%s ago', 'wpcredits-tracker' ), human_time_diff( $last_sync ) ) );
						echo ' (' . esc_html( wp_date( 'Y-m-d H:i', $last_sync ) ) . ')';
					} else {
						esc_html_e( 'Never (showing bundled snapshot)', 'wpcredits-tracker' );
					}
					?>
				</p>
				<?php if ( $next ) : ?>
					<p style="margin:.2em 0;">
						<strong><?php esc_html_e( 'Next scheduled sync:', 'wpcredits-tracker' ); ?></strong>
						<?php echo esc_html( wp_date( 'Y-m-d H:i', $next ) ); ?>
					</p>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px;">
					<input type="hidden" name="action" value="wpct_sync_now" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<?php submit_button( $running ? __( 'Sync running…', 'wpcredits-tracker' ) : __( 'Sync now', 'wpcredits-tracker' ), 'primary', 'submit', false, $running ? array( 'disabled' => 'disabled' ) : array() ); ?>
				</form>
			</div>

			<form method="post" action="options.php" style="margin-top:20px;">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpct_pat"><?php esc_html_e( 'Airtable Personal Access Token', 'wpcredits-tracker' ); ?></label></th>
						<td>
							<input type="password" id="wpct_pat" name="<?php echo esc_attr( WPCT_OPT_SETTINGS ); ?>[airtable_pat]" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $pat_mask ? $pat_mask : 'pat…' ); ?>" />
							<p class="description">
								<?php esc_html_e( 'Stored in the database and used server-side only. Leave blank to keep the current token.', 'wpcredits-tracker' ); ?>
								<?php
								if ( $pat_mask ) :
									?>
									<br /><em><?php echo esc_html( sprintf( /* translators: %s: masked token. */ __( 'Current: %s', 'wpcredits-tracker' ), $pat_mask ) ); ?></em><?php endif; ?>
								<?php
								if ( 'manager' === wpct_airtable_token_source() ) :
									?>
									<br /><em><?php esc_html_e( 'No token is saved here, so syncs use the WPCredits Program Manager\'s Airtable token. A token saved here takes its place.', 'wpcredits-tracker' ); ?></em><?php endif; ?>
								<br /><strong><?php esc_html_e( 'Security:', 'wpcredits-tracker' ); ?></strong> <?php esc_html_e( 'use a token scoped to read-only access to just this base.', 'wpcredits-tracker' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpct_base"><?php esc_html_e( 'Base ID', 'wpcredits-tracker' ); ?></label></th>
						<td>
							<input type="text" id="wpct_base" name="<?php echo esc_attr( WPCT_OPT_SETTINGS ); ?>[base_id]" value="<?php echo esc_attr( $settings['base_id'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'The same Airtable base the WordPress Credits program uses. Table and field IDs are built in (override with the wpct_tables / wpct_fields filters if the base changes).', 'wpcredits-tracker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpct_feed_url"><?php esc_html_e( 'Sponsors feed address', 'wpcredits-tracker' ); ?></label></th>
						<td>
							<input type="url" id="wpct_feed_url" class="regular-text code" name="<?php echo esc_attr( WPCT_OPT_SETTINGS ); ?>[feed_url]" value="<?php echo esc_attr( isset( $settings['feed_url'] ) ? $settings['feed_url'] : '' ); ?>" placeholder="<?php echo esc_attr( WPCT_FEED_URL ); ?>" />
							<p class="description"><?php esc_html_e( 'Where the count of approved sponsors is read from. Leave blank for the WordPress Education Dashboard\'s own feed.', 'wpcredits-tracker' ); ?></p>
							<?php $note = (string) get_option( WPCT_OPT_FEEDNOTE, '' ); if ( '' !== $note ) : ?>
								<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( /* translators: %s: the reason the sponsors feed's count could not be read. */ __( 'The last sync kept the previous count: %s', 'wpcredits-tracker' ), $note ) ); ?></p></div>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'What students say', 'wpcredits-tracker' ); ?></h2>
				<p class="description" style="max-width:820px;">
					<?php esc_html_e( 'The quotes shown under "What students say". Publish a quote only when the student has agreed to it. Clear a quote\'s text to remove it; with every quote removed, the six the plugin ships with are shown again. At most twelve.', 'wpcredits-tracker' ); ?>
				</p>
				<?php
				$voices = WPCT_Voices::get();
				$slots  = min( WPCT_Voices::MAX, count( $voices ) + 2 );
				for ( $i = 0; $i < $slots; $i++ ) :
					$voice = isset( $voices[ $i ] ) ? $voices[ $i ] : array(
						'q'       => '',
						'who'     => '',
						'country' => '',
						'cc'      => '',
						'lang'    => '',
					);
					$name  = WPCT_Voices::OPTION . '[' . $i . ']';
					$id    = 'wpct_voice_' . $i;
					?>
					<fieldset style="border:1px solid #c3c4c7;border-radius:4px;margin:0 0 16px;max-width:820px;padding:12px 16px 16px;">
						<legend style="font-weight:600;padding:0 6px;">
							<?php
							echo esc_html(
								isset( $voices[ $i ] )
									/* translators: %d: the quote's place in the list. */
									? sprintf( __( 'Quote %d', 'wpcredits-tracker' ), $i + 1 )
									: __( 'A new quote', 'wpcredits-tracker' )
							);
							?>
						</legend>
						<p style="margin:0 0 12px;">
							<label for="<?php echo esc_attr( $id ); ?>_q" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Quote', 'wpcredits-tracker' ); ?></label>
							<textarea id="<?php echo esc_attr( $id ); ?>_q" name="<?php echo esc_attr( $name ); ?>[q]" rows="4" class="large-text"><?php echo esc_textarea( $voice['q'] ); ?></textarea>
						</p>
						<p style="margin:0 0 12px;">
							<label for="<?php echo esc_attr( $id ); ?>_who" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Who said it', 'wpcredits-tracker' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $id ); ?>_who" name="<?php echo esc_attr( $name ); ?>[who]" value="<?php echo esc_attr( $voice['who'] ); ?>" class="large-text" aria-describedby="<?php echo esc_attr( $id ); ?>_who_hint" />
							<span class="description" id="<?php echo esc_attr( $id ); ?>_who_hint"><?php esc_html_e( 'As the student agreed to be named, for example a first name and the institution.', 'wpcredits-tracker' ); ?></span>
						</p>
						<p style="display:flex;flex-wrap:wrap;gap:16px;margin:0;">
							<span>
								<label for="<?php echo esc_attr( $id ); ?>_country" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Country', 'wpcredits-tracker' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>_country" name="<?php echo esc_attr( $name ); ?>[country]" value="<?php echo esc_attr( $voice['country'] ); ?>" class="regular-text" />
							</span>
							<span>
								<label for="<?php echo esc_attr( $id ); ?>_cc" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Country code, for the flag (optional)', 'wpcredits-tracker' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>_cc" name="<?php echo esc_attr( $name ); ?>[cc]" value="<?php echo esc_attr( $voice['cc'] ); ?>" size="4" maxlength="2" placeholder="PL" />
							</span>
							<span>
								<label for="<?php echo esc_attr( $id ); ?>_lang" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Language of the quote, if not English (optional)', 'wpcredits-tracker' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>_lang" name="<?php echo esc_attr( $name ); ?>[lang]" value="<?php echo esc_attr( $voice['lang'] ); ?>" size="6" maxlength="12" placeholder="es" />
							</span>
						</p>
					</fieldset>
				<?php endfor; ?>

				<?php submit_button( __( 'Save settings', 'wpcredits-tracker' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'How to display it', 'wpcredits-tracker' ); ?></h2>
			<p><?php esc_html_e( 'Insert the full "WPCredits-Tracker (full)" block for the whole tabbed dashboard, or use the shortcode:', 'wpcredits-tracker' ); ?></p>
			<p><code>[wpcredits_tracker]</code></p>
			<p class="description"><?php esc_html_e( 'The old [education_credits_dashboard] shortcode still works as an alias, so pages from the previous plugin name keep rendering.', 'wpcredits-tracker' ); ?></p>
			<p><?php esc_html_e( 'For a modular layout, the blocks under the "WPCredits-Tracker" category let you place individual sections anywhere: Scale & Momentum, Growth Chart, Partner Map, Field of Study, Skills, What Students Produce, Outcomes & Quality, and Voices.', 'wpcredits-tracker' ); ?></p>

			<h2><?php esc_html_e( 'How the data works', 'wpcredits-tracker' ); ?></h2>
			<p class="description" style="max-width:820px;">
				<?php esc_html_e( 'On each sync the plugin reads the program tables from Airtable, reads each student\'s whole contributions timeline on profiles.wordpress.org for translation activity, and computes the same public aggregates as the upstream WordPress Credits dashboard: the same numbers, hosted natively on this site. Syncs run automatically once a week (Monday 06:00 UTC) and on demand via "Sync now". A bundled snapshot is shown until the first live sync completes.', 'wpcredits-tracker' ); ?>
			</p>
		</div>

		<?php if ( $running ) : ?>
			<script>setTimeout(function(){ location.href = <?php echo wp_json_encode( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>; }, 5000);</script>
		<?php endif; ?>
		<?php
	}
}
