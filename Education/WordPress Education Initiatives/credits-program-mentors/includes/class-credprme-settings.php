<?php
/**
 * Admin settings page.
 *
 * @package CreditsProgramMentors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "Credits Program Mentors" settings page and stores the plugin options.
 */
class CREDPRME_Settings {

	const OPTION_KEY = 'credprme_settings';

	/** The settings of the Airtable connection earlier versions had, the token first. */
	const OLD_KEYS = array( 'api_token', 'source', 'base_id', 'table_id', 'view_id', 'cache_ttl' );

	/**
	 * Constructor. Hooks into WordPress admin.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'init', array( $this, 'remove_old_data' ) );
	}

	/**
	 * Clean up once after an update: delete the token, the other settings and the cached records of
	 * the Airtable connection earlier versions had.
	 *
	 * The old settings themselves say whether there is anything to do, so it runs a single time. A site
	 * with an object cache keeps no rows for the cached records; there they expire by themselves.
	 */
	public function remove_old_data() {
		global $wpdb;

		$saved = get_option( self::OPTION_KEY );
		$old   = array_flip( self::OLD_KEYS );
		if ( ! is_array( $saved ) || ! array_intersect_key( $saved, $old ) ) {
			return;
		}

		update_option( self::OPTION_KEY, array_diff_key( $saved, $old ) );
		delete_option( 'credprme_cache_salt' );

		foreach ( array( 'credprme_records_', 'credprme_error_' ) as $name ) {
			foreach ( array( '_transient_', '_transient_timeout_' ) as $prefix ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix . $name ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'show_map' => true,
		);
	}

	/**
	 * Get the merged plugin settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Register the top-level admin menu item.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Credits Program Mentors', 'credits-program-mentors' ),
			__( 'Credits Program Mentors', 'credits-program-mentors' ),
			'manage_options',
			'credits-program-mentors',
			array( $this, 'render_page' ),
			'dashicons-groups',
			58
		);
	}

	/**
	 * Register the setting, section and fields via the Settings API.
	 */
	public function register_settings() {
		register_setting(
			'credprme_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'credprme_source_section',
			__( 'Mentor source', 'credits-program-mentors' ),
			array( $this, 'render_source_intro' ),
			'credits-program-mentors'
		);

		add_settings_section(
			'credprme_display_section',
			__( 'Display', 'credits-program-mentors' ),
			'__return_false',
			'credits-program-mentors'
		);

		add_settings_field(
			'credprme_field_show_map',
			__( 'Country map', 'credits-program-mentors' ),
			array( $this, 'render_show_map' ),
			'credits-program-mentors',
			'credprme_display_section',
			array( 'label_for' => 'credprme_field_show_map' )
		);
	}

	/**
	 * The source section: how many mentors the site's list holds, or that there is no list.
	 */
	public function render_source_intro() {
		$records = CREDPRME_Source::get_records();

		if ( is_wp_error( $records ) ) {
			$now = $records->get_error_message();
		} else {
			$now = sprintf(
				/* translators: %d: number of mentors. */
				_n( 'The directory shows this site\'s own list of mentors: %d active mentor.', 'The directory shows this site\'s own list of mentors: %d active mentors.', count( $records ), 'credits-program-mentors' ),
				count( $records )
			);
		}

		echo '<p>' . esc_html( $now ) . '</p>';
	}

	/**
	 * Render the Country map field.
	 */
	public function render_show_map() {
		$settings = self::get();

		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
			'credprme_field_show_map',
			esc_attr( self::OPTION_KEY . '[show_map]' ),
			checked( ! empty( $settings['show_map'] ), true, false ),
			esc_html__( 'Show a world map of mentor countries above the list', 'credits-program-mentors' )
		);
		echo '<p class="description">' . esc_html__( 'Highlights the countries mentors come from. Can be overridden per placement with the shortcode attribute map="yes|no".', 'credits-program-mentors' ) . '</p>';
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param array $input Raw submitted values.
	 * @return array
	 */
	public function sanitize( $input ) {
		return array(
			'show_map' => ! empty( $input['show_map'] ),
		);
	}

	/**
	 * Render the full settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Credits Program Mentors', 'credits-program-mentors' ); ?></h1>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'credprme_settings_group' );
				do_settings_sections( 'credits-program-mentors' );
				submit_button();
				?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'How to display mentors', 'credits-program-mentors' ); ?></h2>
			<p><?php echo esc_html__( 'Add this shortcode to any post or page (in the Editor, use a “Shortcode” block):', 'credits-program-mentors' ); ?></p>
			<p><code>[credits_program_mentors]</code></p>
			<p><?php echo esc_html__( 'Optional attributes:', 'credits-program-mentors' ); ?></p>
			<ul style="list-style:disc;margin-left:20px;">
				<li><code>layout="grid|table"</code>: <?php echo esc_html__( 'card grid (default) or a plain table.', 'credits-program-mentors' ); ?></li>
				<li><code>limit="10"</code>: <?php echo esc_html__( 'maximum number of mentors to show.', 'credits-program-mentors' ); ?></li>
				<li><code>columns="3"</code>: <?php echo esc_html__( 'number of columns in grid layout (1 to 6).', 'credits-program-mentors' ); ?></li>
				<li><code>country="Spain"</code>: <?php echo esc_html__( 'only mentors from a given country.', 'credits-program-mentors' ); ?></li>
				<li><code>language="English"</code>: <?php echo esc_html__( 'only mentors who speak a given language.', 'credits-program-mentors' ); ?></li>
				<li><code>fields="Full Name,Country"</code>: <?php echo esc_html__( 'restrict which fields are shown, in order.', 'credits-program-mentors' ); ?></li>
				<li><code>photos="yes|no"</code>: <?php echo esc_html__( 'show each mentor’s WordPress.org profile photo (default yes).', 'credits-program-mentors' ); ?></li>
				<li><code>photo_size="80"</code>: <?php echo esc_html__( 'profile photo size in pixels.', 'credits-program-mentors' ); ?></li>
				<li><code>filters="yes|no"</code>: <?php echo esc_html__( 'show the front-end filter bar (Sponsorship, Language, Country). Default yes.', 'credits-program-mentors' ); ?></li>
				<li><code>sponsorship="yes|no"</code> - <?php echo esc_html__( 'show who is sponsored: the Sponsored chip, the sponsor fields and the Sponsorship filter. Default yes.', 'credits-program-mentors' ); ?></li>
				<li><code>map="yes|no"</code>: <?php echo esc_html__( 'show the country map. Defaults to the Country map setting above.', 'credits-program-mentors' ); ?></li>
			</ul>
			<p><em><?php echo esc_html__( 'Example:', 'credits-program-mentors' ); ?></em> <code>[credits_program_mentors layout="grid" columns="3" language="Spanish"]</code></p>
		</div>
		<?php
	}
}
