<?php
/**
 * Where a decision goes back to: its wp-admin screen, or the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A two-value allowlist for the page a handler returns to.
 *
 * The Administrator Dashboard posts the wp-admin queue's own decisions, and each of those
 * handlers used to redirect to its screen. A posted URL is never followed: `admin` and
 * `dashboard` are the two places, each mapped to a URL this class builds, and anything
 * else is the handler's default. That is the rule `WPCPM_Request::is_explicit_redirect()`
 * set for the login redirect, kept here for forms (design of 4 September 2026, decision 3).
 */
final class WPCPM_Return {
	/** The posted field naming the place. */
	const FIELD = 'wpcpm_return';
	/** The posted field naming the card to land on. */
	const ANCHOR_FIELD = 'wpcpm_return_to';
	/** The posted field naming the item of that card a press was made on, by its post ID (1.123.145). */
	const ITEM_FIELD = 'wpcpm_return_item';
	/** The posted field naming the dashboard's view a press was made on, when that view is its own page (1.123.139). */
	const VIEW_FIELD = 'wpcpm_return_view';
	/** The posted field naming the one school that view showed, by its record, or the one company, by its key. */
	const RECORD_FIELD = 'wpcpm_return_record';
	/** The posted field naming which of the view's lists the press was made on, as the view's filter names it. */
	const SHOW_FIELD = 'wpcpm_return_show';

	/** The field that holds what that list was narrowed to, sorted by and its page: the list's own arguments, by name. */
	const LIST_FIELD = 'wpcpm_return_list';
	/** The posted field naming the part of a company's page a press was made on, one of PARTS (1.123.143). */
	const PART_FIELD = 'wpcpm_return_part';
	/** The posted field naming the report whose editor it was made in, by its ID. */
	const REPORT_FIELD = 'wpcpm_return_report';
	/**
	 * The parts of a company's page, and the form that adds a company, by their ids without `wpcpm-`. A press names one of
	 * these and never an address, as ANCHORS does for the cards.
	 */
	const PARTS = array( 'sponsor-now', 'sponsor-people', 'sponsor-record', 'sponsor-agreement', 'sponsor-reports', 'sreport-editor', 'sponsor-offers', 'sponsor-add' );
	/** The handler's own wp-admin screen, which is also what a missing value means. */
	const ADMIN = 'admin';
	/** The Administrator Dashboard. */
	const DASHBOARD = 'dashboard';
	/**
	 * The ids the dashboard's sections carry, minus the `wpcpm-` prefix.
	 *
	 * Every one of the Administrator Dashboard's cards, and the attention strip above them: a
	 * card's key, which the dashboards' shell prints as the card's anchor there, is one of these.
	 * `offers-low`, `interests` and `sponsors` were missing while no decision was posted from
	 * those three cards, which made that rule false for a quarter of the cards and left a trap
	 * for the first decision put on one of them: `field()` drops an anchor this list does not
	 * name, silently (deep check FADMN-6).
	 */
	const ANCHORS = array( 'attention', 'applications', 'agreements', 'reports', 'requests', 'registrations', 'enrollments', 'graduation', 'student-interests', 'mentor-applications', 'sponsor-applications', 'sponsor-posts', 'sponsor-offers-review', 'sponsor-events', 'sponsor-agreements', 'offers-low', 'duplicates', 'interests', 'sponsors', 'tiers-ending', 'sponsor-reports', 'programs', 'mentor-engagement', 'mentor-impact', 'health', 'quiet-students' );

	/**
	 * Print the hidden fields that bring a decision back to the dashboard.
	 *
	 * Nothing is printed for the wp-admin default, so a form the queue draws on its own
	 * screen is byte for byte what it was.
	 *
	 * @param string $where  ADMIN or DASHBOARD.
	 * @param string $anchor One of ANCHORS, or '' for the top of the page.
	 * @param int    $item   The item of that card the form decides, by its post ID, whose line is open when the page
	 *                       comes back; 0 for none.
	 */
	public static function field( $where, $anchor = '', $item = 0 ) {
		if ( self::DASHBOARD !== $where ) {
			return;
		}

		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD ), esc_attr( self::DASHBOARD ) );

		if ( in_array( (string) $anchor, self::ANCHORS, true ) ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ANCHOR_FIELD ), esc_attr( $anchor ) );

			if ( (int) $item > 0 ) {
				printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::ITEM_FIELD ), (int) $item );
			}
		}

		self::work_fields();
	}

	/**
	 * Print whose work the page showed: a decision comes back to the same page, not to everybody's.
	 */
	private static function work_fields(): void {
		if ( ! class_exists( 'WPCPM_Work_Filter' ) ) {
			return;
		}

		foreach ( WPCPM_Work_Filter::args( WPCPM_Work_Filter::asked() ) as $name => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * Whose work the page a press was made on showed, from the fields `work_fields()` printed.
	 *
	 * @return array<string, string> `WPCPM_Work_Filter::args()`.
	 */
	private static function work(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The handler has checked its nonce before it asks for the way back; each value is checked in asked().
		return class_exists( 'WPCPM_Work_Filter' ) ? WPCPM_Work_Filter::args( WPCPM_Work_Filter::asked( $_POST ) ) : array();
	}

	/**
	 * Print the hidden fields that bring a press back to a view of the dashboard, and to the one school it showed.
	 *
	 * Nothing is printed for a view the dashboard does not draw: the press then goes back to its handler's own
	 * screen, as a form with no fields does.
	 *
	 * @param string $view   One of the dashboard's views, as in `?wpcpm_view=`.
	 * @param string $record The school's record ID, on the Sponsors view the company's key, or '' for the view's own list.
	 * @param string $show   Which of its lists, as its filter names it, or '' for the one it opens with.
	 * @param array  $chosen What that list is narrowed to, sorted by and its page, as its address holds them.
	 */
	public static function view_field( string $view, string $record = '', string $show = '', array $chosen = array() ): void {
		if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) || ! WPCPM_Administrators_Dashboard::is_view( $view ) ) {
			return;
		}

		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD ), esc_attr( self::DASHBOARD ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::VIEW_FIELD ), esc_attr( $view ) );

		if ( '' !== self::one_arg( $view, $record ) ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::RECORD_FIELD ), esc_attr( $record ) );
		}

		if ( '' !== $show ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::SHOW_FIELD ), esc_attr( $show ) );
		}

		foreach ( $chosen as $name => $value ) {
			if ( '' !== (string) $value ) {
				printf( '<input type="hidden" name="%1$s[%2$s]" value="%3$s" />', esc_attr( self::LIST_FIELD ), esc_attr( (string) $name ), esc_attr( (string) $value ) );
			}
		}

		self::work_fields();
	}

	/**
	 * Print, after `view_field()`, the part of a company's page a form stands in: the press comes back to it, and its
	 * outcome is said there.
	 *
	 * @param string $part   One of PARTS; nothing is printed for anything else.
	 * @param int    $report The report whose editor the form stands in, or 0.
	 */
	public static function part_field( string $part, int $report = 0 ): void {
		if ( ! in_array( $part, self::PARTS, true ) ) {
			return;
		}

		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::PART_FIELD ), esc_attr( $part ) );

		if ( $report > 0 ) {
			printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::REPORT_FIELD ), (int) $report );
		}
	}

	/**
	 * The part of a company's page this press was made on.
	 *
	 * @return string One of PARTS, or '' for a press made anywhere else.
	 */
	public static function part(): string {
		if ( self::DASHBOARD !== WPCPM_Request::posted_key( self::FIELD ) || 'sponsors' !== WPCPM_Request::posted_key( self::VIEW_FIELD ) ) {
			return '';
		}

		$part = WPCPM_Request::posted_key( self::PART_FIELD );

		return in_array( $part, self::PARTS, true ) && class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url() && WPCPM_Administrators_Dashboard::is_view( 'sponsors' ) ? $part : '';
	}

	/**
	 * One part of a company's page, for a press that comes back to it or opens it; the part is named for the outcome.
	 *
	 * @param string $key    The company's key, or '' for the form that adds one.
	 * @param string $part   One of PARTS.
	 * @param int    $report The report to open in the editor, or 0.
	 * @return string
	 */
	public static function part_url( string $key, string $part, int $report = 0 ): string {
		if ( $report > 0 ) {
			$url = WPCPM_Sponsor_Record_View::report_url( $report, $key );
		} elseif ( 'sponsor-add' === $part ) {
			$url = WPCPM_Sponsor_Record_View::add_url();
		} else {
			$url = WPCPM_Sponsor_Record_View::url( $key, $part );
		}

		WPCPM_Dashboard_Card::target( 'wpcpm-' . $part );

		// A key that is no company's comes back to the list.
		return strtok( '' !== $url ? $url : (string) WPCPM_Administrators_Dashboard::view_url( 'sponsors' ), '#' ) . '#wpcpm-' . $part;
	}

	/**
	 * The argument that opens one school or one company in a view. A company that came with the move has a key of a
	 * school's shape, so the view decides which of the two it is, never the key.
	 *
	 * @param string $view   One of the dashboard's views.
	 * @param string $record The key posted or printed.
	 * @return string '' for a value that is no key of that view.
	 */
	private static function one_arg( string $view, string $record ): string {
		if ( 'sponsors' === $view ) {
			return class_exists( 'WPCPM_Sponsors_Index' ) && WPCPM_Sponsors_Index::is_key( $record ) ? WPCPM_Administrators_Dashboard::ARG_SPONSOR : '';
		}

		return WPCPM_Mentors_Sync::is_record_id( $record ) ? WPCPM_Administrators_Dashboard::ARG_INSTITUTION : '';
	}

	/**
	 * What the list a press was made on was narrowed to, from its fields: that list's own arguments alone, one value
	 * each, ready for an address. The list reads each value as it reads one from an address, so none is trusted here.
	 *
	 * @param string $arg The argument that names the list, as in `wpcpm_reports_show`.
	 * @return array<string, string>
	 */
	private static function chosen( string $arg ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The handler has checked its nonce before it asks for the way back; each name and value is checked below.
		$posted = isset( $_POST[ self::LIST_FIELD ] ) ? wp_unslash( $_POST[ self::LIST_FIELD ] ) : array();
		$own    = '#^' . preg_quote( substr( $arg, 0, -strlen( 'show' ) ), '#' ) . '[a-z_]+\z#';
		$out    = array();

		foreach ( is_array( $posted ) ? $posted : array() as $name => $value ) {
			$value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';

			if ( '' !== $value && $arg !== $name && 1 === preg_match( $own, (string) $name ) ) {
				$out[ (string) $name ] = rawurlencode( $value );
			}
		}

		return $out;
	}

	/**
	 * The URL a handler redirects to after its decision.
	 *
	 * @param string $default The handler's own screen.
	 * @return string
	 */
	public static function url( $default ) {
		$default = (string) $default;

		if ( self::DASHBOARD !== WPCPM_Request::posted_key( self::FIELD ) ) {
			return $default;
		}

		// The page may not exist: the module has not been activated, or the page was
		// deleted. The default is the screen the handler belongs to, never the front page.
		if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
			return $default;
		}

		$page = (string) WPCPM_Administrators_Dashboard::page_url();

		if ( '' === $page ) {
			return $default;
		}

		$view = WPCPM_Request::posted_key( self::VIEW_FIELD );

		// A view of its own (1.123.139): its name is one the dashboard draws, never an address, and the view prints
		// the outcome itself, so no card is named for it.
		if ( '' !== $view && WPCPM_Administrators_Dashboard::is_view( $view ) ) {
			$url    = (string) WPCPM_Administrators_Dashboard::view_url( $view );
			$record = trim( WPCPM_Request::posted_text( self::RECORD_FIELD ) );
			$show   = WPCPM_Request::posted_key( self::SHOW_FIELD );
			$arg    = (string) WPCPM_Administrators_Dashboard::show_arg( $view );
			$one    = self::one_arg( $view, $record );
			$part   = self::part();

			// A part of a company's page (1.123.143), which says the outcome where the press was made.
			if ( '' !== $part ) {
				return self::part_url( $record, $part, WPCPM_Request::posted_id( self::REPORT_FIELD ) );
			}

			if ( '' !== $one ) {
				$url = (string) add_query_arg( $one, rawurlencode( $record ), $url );
			}

			// The view itself holds the lists it has: a name it does not know opens its first one.
			$keep = '' === $arg ? array() : ( '' !== $show ? array( $arg => rawurlencode( $show ) ) : array() ) + self::chosen( $arg );

			return self::showing( array() !== $keep ? (string) add_query_arg( $keep, $url ) : $url, self::work() );
		}

		$anchor = WPCPM_Request::posted_key( self::ANCHOR_FIELD );
		$shown  = self::work();

		if ( ! in_array( $anchor, self::ANCHORS, true ) ) {
			return self::showing( $page, $shown );
		}

		// The decision's outcome is printed inside the card it comes back to (SDB-02, 1.123.58), at the view
		// that draws the card (1.123.71), with the line of the item it was made on open (1.123.145).
		WPCPM_Dashboard_Card::target( 'wpcpm-' . $anchor, WPCPM_Request::posted_id( self::ITEM_FIELD ) );

		return self::showing( WPCPM_Administrators_Dashboard::card_url( $anchor ), $shown );
	}

	/**
	 * An address with whose work it shows; the address as it is while it shows everybody's.
	 *
	 * @param string   $url   The address, with its anchor.
	 * @param string[] $shown `WPCPM_Work_Filter::args()`.
	 * @return string
	 */
	private static function showing( $url, array $shown ) {
		return array() === $shown ? $url : add_query_arg( array_map( 'rawurlencode', $shown ), $url );
	}

	/**
	 * Print "Open on the Administrator Dashboard": the way from a wp-admin screen that reads a queue
	 * to the place on the dashboard where it is decided.
	 *
	 * The address is the page, then the element id of one item of the card when the caller names
	 * one, so the reader lands on the item the screen was showing, else `#wpcpm-` and the card's id,
	 * the address a decision posted from that card comes back to (`url()`), so the way in and the
	 * way back land on the same card. One printer for every screen and block that links there,
	 * beside the card ids it reads; a block that ends in a line of its own markup, as the review
	 * blocks do, names the paragraph's class.
	 *
	 * Nothing is printed for a card the dashboard does not have, and nothing while its page is
	 * missing: there is nowhere to link, and the caller says so in its own place, in the words
	 * `WPCPM_Administrators_Dashboard::page_missing()` keeps for it.
	 *
	 * A list that prints the link on every row names the row's item (Scan release 2, SPA-19): the name follows the
	 * link's words for a screen reader alone, so the rows do not all read the same.
	 *
	 * @param string $card      One of ANCHORS: the card that decides what the link is printed for.
	 * @param string $item      The element id of one item on that card, or '' for the card itself.
	 * @param string $css_class The paragraph's class, or '' for none.
	 * @param string $context   The item's name, for a screen reader, or '' for none.
	 */
	public static function render_dashboard_link( $card, $item = '', $css_class = '', $context = '' ) {
		if ( ! in_array( (string) $card, self::ANCHORS, true ) || ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
			return;
		}

		$page = (string) WPCPM_Administrators_Dashboard::page_url();

		if ( '' === $page ) {
			return;
		}

		$css_class = sanitize_html_class( (string) $css_class );
		$context   = trim( (string) $context );

		printf(
			'<p%1$s><a href="%2$s">%3$s%4$s</a></p>',
			'' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '',
			esc_url( WPCPM_Administrators_Dashboard::card_url( (string) $card, (string) $item ) ),
			esc_html__( 'Open on the Administrator Dashboard', 'wpcredits-program-manager' ),
			'' !== $context ? '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>' : ''
		);
	}
}
