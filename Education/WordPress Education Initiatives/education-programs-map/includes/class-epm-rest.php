<?php
/**
 * REST API endpoint that feeds the public-facing map.
 *
 * @package Education_Programs_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves institutions and programs to the frontend map over the REST API.
 */
class EPM_REST {

	/**
	 * Hook route registration into the rest_api_init action.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the institutions and programs routes.
	 */
	public function register_routes() {
		register_rest_route(
			'education-programs-map/v1',
			'/institutions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_institutions' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'program' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'education-programs-map/v1',
			'/programs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_programs' ),
				'permission_callback' => array( $this, 'edit_permission_check' ),
			)
		);
	}

	/**
	 * Restrict the /programs route to users who can edit posts (i.e. block editor users).
	 *
	 * @return bool
	 */
	public function edit_permission_check() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Return the program key => label map, used to populate the block editor's Program control.
	 *
	 * @return WP_REST_Response
	 */
	public function get_programs() {
		return new WP_REST_Response( EPM_DB::get_programs(), 200 );
	}

	/**
	 * Turn an institution's stored event list into JSON-friendly entries, with a
	 * display label formatted using the site's own date format and locale.
	 *
	 * @param object $institution Institution row.
	 * @return array[]
	 */
	private static function prepare_events( $institution ) {
		$events = EPM_DB::parse_events( $institution->events ?? '' );

		return array_values(
			array_map(
				static function ( $event ) {
					$date = isset( $event['date'] ) ? (string) $event['date'] : '';

					// The source stores date-only values; anchoring at midday keeps the
					// formatted label on the intended day regardless of the site's timezone.
					$timestamp = '' !== $date ? strtotime( $date . ' 12:00:00' ) : false;

					return array(
						'venue'     => isset( $event['venue'] ) ? (string) $event['venue'] : '',
						'date'      => $date,
						'dateLabel' => $timestamp ? date_i18n( get_option( 'date_format' ), $timestamp ) : $date,
						'url'       => isset( $event['url'] ) ? esc_url_raw( (string) $event['url'] ) : '',
						'organizer' => isset( $event['organizer'] ) ? (string) $event['organizer'] : '',
					);
				},
				$events
			)
		);
	}

	/**
	 * Return institutions as a JSON-friendly array for the frontend map.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response
	 */
	public function get_institutions( WP_REST_Request $request ) {
		$program      = $request->get_param( 'program' );
		$institutions = EPM_DB::get_all( is_string( $program ) ? $program : '', true );
		$programs     = EPM_DB::get_programs();

		$data = array_map(
			function ( $institution ) use ( $programs ) {
				$program_keys = EPM_DB::parse_programs( $institution->programs );

				return array(
					'id'             => (int) $institution->id,
					'name'           => $institution->name,
					'city'           => $institution->city,
					'country'        => $institution->country,
					'latitude'       => (float) $institution->latitude,
					'longitude'      => (float) $institution->longitude,
					'programs'       => $program_keys,
					'programLabels'  => array_map(
						function ( $key ) use ( $programs ) {
							return $programs[ $key ] ?? $key;
						},
						$program_keys
					),
					'eventCount'     => (int) $institution->event_count,
					'events'         => self::prepare_events( $institution ),
					'website'        => esc_url_raw( $institution->website ),
					'wpccUrl'        => esc_url_raw( $institution->wpcc_url ),
					'studentClubUrl' => esc_url_raw( $institution->student_club_url ),
				);
			},
			$institutions
		);

		return new WP_REST_Response( $data, 200 );
	}
}
