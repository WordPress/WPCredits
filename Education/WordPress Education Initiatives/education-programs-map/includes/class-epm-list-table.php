<?php
/**
 * List table for browsing institutions in the Dashboard.
 *
 * @package Education_Programs_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists institutions in the Dashboard, with edit and delete row actions.
 */
class EPM_List_Table extends WP_List_Table {

	/**
	 * Set the table's singular and plural labels.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'institution',
				'plural'   => 'institutions',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Return the table's columns as column ID => heading.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'name'        => __( 'Institution', 'education-programs-map' ),
			'city'        => __( 'City', 'education-programs-map' ),
			'country'     => __( 'Country', 'education-programs-map' ),
			'program'     => __( 'Program', 'education-programs-map' ),
			'event_count' => __( 'Events', 'education-programs-map' ),
			'coordinates' => __( 'Coordinates', 'education-programs-map' ),
		);
	}

	/**
	 * Return the columns that can be sorted, as column ID => sort arguments.
	 *
	 * @return array<string,array>
	 */
	protected function get_sortable_columns() {
		return array(
			'name'    => array( 'name', false ),
			'city'    => array( 'city', false ),
			'program' => array( 'program', false ),
		);
	}

	/**
	 * Show the message used when no institutions exist yet.
	 */
	public function no_items() {
		esc_html_e( 'No institutions have been added yet.', 'education-programs-map' );
	}

	/**
	 * Load the rows for the current program filter into the table.
	 */
	public function prepare_items() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, no state change.
		$program = isset( $_REQUEST['program'] ) ? sanitize_key( wp_unslash( $_REQUEST['program'] ) ) : '';

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items           = EPM_DB::get_all( $program );
	}

	/**
	 * Render the name column, with the edit and delete row actions.
	 *
	 * @param object $item Institution row.
	 * @return string
	 */
	protected function column_name( $item ) {
		$edit_url = add_query_arg(
			array(
				'page' => 'epm-add-new',
				'id'   => $item->id,
			),
			admin_url( 'admin.php' )
		);

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'   => 'epm-institutions',
					'action' => 'delete',
					'id'     => $item->id,
				),
				admin_url( 'admin.php' )
			),
			'epm_delete_institution_' . $item->id
		);

		$actions = array(
			'edit'   => sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), esc_html__( 'Edit', 'education-programs-map' ) ),
			'delete' => sprintf(
				'<a href="%s" onclick="return confirm(\'%s\');">%s</a>',
				esc_url( $delete_url ),
				esc_js( __( 'Delete this institution? This cannot be undone.', 'education-programs-map' ) ),
				esc_html__( 'Delete', 'education-programs-map' )
			),
		);

		$hidden_badge = '';
		if ( ! empty( $item->hidden ) ) {
			$hidden_badge = ' <span class="epm-hidden-badge" title="' . esc_attr__( 'Hidden from the public map — its Airtable record is no longer Confirmed.', 'education-programs-map' ) . '">' . esc_html__( 'Hidden', 'education-programs-map' ) . '</span>';

			// An institution of the Education Directory feed has no Airtable record: it is hidden when the feed stops listing it.
			if ( ! empty( $item->airtable_id ) && EPM_Airtable::is_feed_id( $item->airtable_id ) ) {
				$hidden_badge = ' <span class="epm-hidden-badge" title="' . esc_attr__( 'Hidden from the public map: the Education Directory feed no longer lists it.', 'education-programs-map' ) . '">' . esc_html__( 'Hidden', 'education-programs-map' ) . '</span>';
			}
		}

		return sprintf( '<strong><a href="%s">%s</a></strong>%s%s', esc_url( $edit_url ), esc_html( $item->name ), $hidden_badge, $this->row_actions( $actions ) );
	}

	/**
	 * Render the program column from the institution's stored program keys.
	 *
	 * @param object $item Institution row.
	 * @return string
	 */
	protected function column_program( $item ) {
		$all_programs = EPM_DB::get_programs();
		$keys         = EPM_DB::parse_programs( $item->programs );

		if ( empty( $keys ) ) {
			return '&#8212;';
		}

		$labels = array_map(
			function ( $key ) use ( $all_programs ) {
				return isset( $all_programs[ $key ] ) ? $all_programs[ $key ] : $key;
			},
			$keys
		);

		return esc_html( implode( ', ', $labels ) );
	}

	/**
	 * Render the coordinates column.
	 *
	 * @param object $item Institution row.
	 * @return string
	 */
	protected function column_coordinates( $item ) {
		return esc_html( $item->latitude . ', ' . $item->longitude );
	}

	/**
	 * Render any column that has no dedicated method.
	 *
	 * @param object $item        Institution row.
	 * @param string $column_name Column ID.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item->$column_name ) ? esc_html( $item->$column_name ) : '';
	}
}
