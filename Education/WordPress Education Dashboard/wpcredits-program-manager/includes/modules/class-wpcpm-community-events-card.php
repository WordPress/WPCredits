<?php
/**
 * The card of the community events on the Settings page: the switch and, while it is on, when the lists were last read well
 * and how many events each has: one list for each country, and that of the WordCamps. The list of the WordPress groups is the
 * last, with how many of them are active.
 *
 * `WPCPM_Settings_Cards` draws it among the others, which hold its name and its first line.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The switch of the community events and what was read.
 */
final class WPCPM_Community_Events_Card {

	/**
	 * What the card holds, for its head: it starts closed.
	 *
	 * @param array $settings Current settings.
	 * @return string
	 */
	public static function phrase( array $settings ): string {
		if ( empty( $settings[ WPCPM_Community_Events::SETTING ] ) ) {
			return __( 'Off', 'wpcredits-program-manager' );
		}

		$record = WPCPM_Community_Events::record();
		$lands  = count( $record['countries'] );
		$events = (int) array_sum( array_column( $record['countries'], 'count' ) );
		/* translators: %s: a number of WordCamps. */
		$camps = sprintf( _n( '%s WordCamp', '%s WordCamps', $record['camps']['count'], 'wpcredits-program-manager' ), number_format_i18n( $record['camps']['count'] ) );

		if ( 0 === $record['tried'] ) {
			return __( 'On, not read yet', 'wpcredits-program-manager' );
		}

		if ( 0 === $events && 0 === $record['camps']['count'] ) {
			return __( 'On, no events', 'wpcredits-program-manager' );
		}

		if ( 0 === $events ) {
			/* translators: %s: a number of WordCamps, as "9 WordCamps". */
			return sprintf( __( 'On, %s', 'wpcredits-program-manager' ), $camps );
		}

		/* translators: 1: a number of events, as "12 events", 2: a number of countries, as "3 countries". */
		$words = __( 'On, %1$s in %2$s', 'wpcredits-program-manager' );

		if ( 0 !== $record['camps']['count'] ) {
			/* translators: 1: a number of events, as "12 events", 2: a number of countries, as "3 countries", 3: a number of WordCamps, as "9 WordCamps". */
			$words = __( 'On, %1$s in %2$s, %3$s', 'wpcredits-program-manager' );
		}

		return sprintf(
			$words,
			/* translators: %s: a number of events. */
			sprintf( _n( '%s event', '%s events', $events, 'wpcredits-program-manager' ), number_format_i18n( $events ) ),
			/* translators: %s: a number of countries. */
			sprintf( _n( '%s country', '%s countries', $lands, 'wpcredits-program-manager' ), number_format_i18n( $lands ) ),
			$camps
		);
	}

	/**
	 * The card's fields: the switch and, while it is on, what was read.
	 *
	 * @param array $settings Current settings.
	 */
	public static function render_fields( array $settings ): void {
		WPCPM_Settings_Cards::box(
			WPCPM_Community_Events::SETTING,
			__( 'Show WordPress community events to students', 'wpcredits-program-manager' ),
			__( 'On the Events page of their Student Report Card: near their school, in its country, WordCamps and online.', 'wpcredits-program-manager' ),
			$settings
		);

		if ( ! empty( $settings[ WPCPM_Community_Events::SETTING ] ) ) {
			echo self::read(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped below and in WPCPM_UI.
		}
	}

	/**
	 * When the last good reading was, and the lists with what each has now: the countries, then the WordCamps, then the groups.
	 *
	 * @return string Escaped markup.
	 */
	private static function read(): string {
		$record = WPCPM_Community_Events::record();
		$lands  = $record['countries'];

		if ( 0 === $record['tried'] ) {
			return WPCPM_UI::intro( __( 'Not read yet. The first reading starts by itself in a few minutes.', 'wpcredits-program-manager' ) );
		}

		uasort(
			$lands,
			static function ( array $one, array $other ): int {
				return strcasecmp( remove_accents( $one['name'] ), remove_accents( $other['name'] ) );
			}
		);

		$lands['camps']  = $record['camps'];
		$lands['groups'] = $record['groups'];

		$last    = (int) max( array_column( $lands, 'at' ) );
		$columns = array(
			array(
				'label'  => __( 'List', 'wpcredits-program-manager' ),
				'header' => 'row',
			),
			array(
				'label' => __( 'How many', 'wpcredits-program-manager' ),
				'kind'  => 'num',
			),
			array(
				'label' => __( 'Last good reading', 'wpcredits-program-manager' ),
				'kind'  => 'date',
			),
		);

		$lead = __( 'There is no good reading yet. Events still to come and active groups, by list:', 'wpcredits-program-manager' );

		if ( $last > 0 ) {
			/* translators: %s: a date and time. */
			$lead = sprintf( __( 'Last good reading: %s. Events still to come and active groups, by list:', 'wpcredits-program-manager' ), WPCPM_Dates::moment( $last ) );
		}

		$out  = WPCPM_UI::intro( $lead );
		$out .= WPCPM_UI::table_open( $columns, array( 'end' => true ) );

		foreach ( $lands as $land ) {
			$when = $land['at'] > 0
				? esc_html( WPCPM_Dates::moment( $land['at'] ) )
				/* translators: A table cell on its own, not a word inside a sentence. */
				: esc_html__( 'Never', 'wpcredits-program-manager' );
			$when .= $land['failed'] ? WPCPM_UI::cell_sub( __( 'The last try got no good answer.', 'wpcredits-program-manager' ) ) : '';

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], esc_html( $land['name'] ) )
				. WPCPM_UI::cell( $columns[1], esc_html( number_format_i18n( $land['count'] ) ) )
				. WPCPM_UI::cell( $columns[2], $when )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}
}
