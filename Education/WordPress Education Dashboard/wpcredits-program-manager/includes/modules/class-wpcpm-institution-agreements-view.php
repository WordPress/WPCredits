<?php
/**
 * The Agreements view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see every school's Collaboration Agreement, at `?wpcpm_view=institution-agreements`: what the
 * wp-admin Institutions screen's Agreements tab held.
 *
 * **The list** shows one of four sets, each with its count: the Confirmed schools with no agreement in force (the one it
 * opens with), the agreements in force, the revoked ones with nothing newer accepted or waiting for review, and, only
 * while there is one, the schools whose agreement and whose row in the site's list say different things. Under the filter,
 * Find, the Administrator, the country and, for the agreements in force, the template version; then one table a page at a
 * time, and the whole list as a CSV file. The counts are the whole program's, whatever is chosen, and hold no test
 * school; a list shows one, marked, and says it apart. Each row names what to do next.
 *
 * **One school** (`WPCPM_Administrators_Dashboard::ARG_INSTITUTION`): what stands, and the one press there is: Revoke,
 * with the note every member receives, or Reinstate. Both are the agreement class's own handlers, unchanged; the press
 * comes back to this school (`WPCPM_Return::view_field()`).
 *
 * **The template**, folded under the list: the version the site generates, the day it was copied from the program's Doc,
 * and how many agreements in force were signed against each version.
 *
 * Everything is read once a request: the schools as Partnerships reads them, their agreements together
 * (`WPCPM_Institution_Agreement::summaries()`). The view changes no record. It is there only once the site keeps the
 * record of institutions.
 */
final class WPCPM_Institution_Agreements_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'institution-agreements';

	/** The set shown, one of `SHOW`. */
	const ARG_SHOW = 'wpcpm_agreements_show';

	/** Find: words a school's name holds. */
	const ARG_FIND = 'wpcpm_agreements_find';

	/** Narrow to an Administrator's schools, by their user ID; `none` for the ones assigned to nobody. */
	const ARG_ADMIN = 'wpcpm_agreements_admin';

	/** Narrow to a country, by its name; `none` for the schools with none recorded. */
	const ARG_COUNTRY = 'wpcpm_agreements_country';

	/** Narrow the agreements in force to a template version; `none` for the ones with none recorded. */
	const ARG_VERSION = 'wpcpm_agreements_version';

	/** The list's prefix in the address: its sort, its direction, its page and its rows a page (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_agreements';

	/** The action that sends the list as a CSV file, and the action of its nonce. */
	const ACTION_CSV = 'wpcpm_agreements_csv';

	/** The template's fold. */
	const TEMPLATE = 'wpcpm-agreements-template';

	/** What a field is asked with for the schools that have no value. */
	const NONE = 'none';

	/** Confirmed, with no agreement in force. */
	const MISSING = 'missing';

	/** In force: accepted on the site, or recorded on file. */
	const FORCE = 'force';

	/** Revoked, with nothing newer accepted or waiting for review. */
	const REVOKED = 'revoked';

	/** The agreement and the site's list of institutions say different things. */
	const DIFFER = 'differ';

	/** The sets, in the filter's order; the first is the one the view opens with. */
	const SHOW = array( self::MISSING, self::FORCE, self::REVOKED, self::DIFFER );

	/**
	 * Every school with its agreement, read once for the request.
	 *
	 * @var array<string, array>|null
	 */
	private static $rows = null;

	/**
	 * Hook the CSV's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * Forget what was read, so the next drawing reads the site again.
	 */
	public static function forget(): void {
		self::$rows = null;
	}

	/**
	 * Whether the view is the page's: only once the site keeps the record of institutions.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return WPCPM_Institution_Talks_View::shown();
	}

	/**
	 * The view's address, or one school's page on it.
	 *
	 * @param string $record The school's record ID, or ''.
	 * @param string $show   The set it is opened from, which it leads back to; the first one is left out.
	 * @return string Not escaped.
	 */
	public static function page( string $record = '', string $show = self::MISSING ): string {
		return self::url(
			array(
				self::ARG_SHOW => self::MISSING === $show ? '' : $show,
				WPCPM_Administrators_Dashboard::ARG_INSTITUTION => $record,
			)
		);
	}

	/**
	 * One school's page opened from the list: its address with what the reader had chosen there, for its way back.
	 *
	 * @param string $record The school's record ID.
	 * @param string $show   The set it is opened from.
	 * @return string Not escaped.
	 */
	private static function opened( string $record, string $show ): string {
		return WPCPM_List_State::address( self::page( $record, $show ), self::chosen() );
	}

	/**
	 * Where a search that finds nothing here finds something. There is no set of every school, so it is the first other
	 * set that holds one. The template version is asked only of the agreements in force, so another set is asked without.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return array `WPCPM_UI::wider()`; empty when no set holds any.
	 */
	private static function elsewhere( string $show, string $find, array $narrow ): array {
		$narrow = array( 'version' => '' ) + $narrow;

		foreach ( array_diff_key( self::tabs(), array( $show => '' ) ) as $set => $name ) {
			$count = count( self::picked( $set, $find, $narrow ) );

			if ( $count > 0 ) {
				return WPCPM_UI::wider( $count, $name, self::address( $set, $find, $narrow ) );
			}
		}

		return array();
	}

	/**
	 * What the reader had chosen in the list besides the set: the search, the narrowing, the sort and the page.
	 *
	 * @return array<string, string> Argument => value.
	 */
	private static function chosen(): array {
		return array_diff_key( WPCPM_List_State::carried( self::PREFIX ), array( self::ARG_SHOW => '' ) );
	}

	/**
	 * Draw the view, or one school's agreement when one is asked for.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		$record = self::asked( WPCPM_Administrators_Dashboard::ARG_INSTITUTION );

		if ( '' !== $record ) {
			self::render_school( $record, $frame );

			return;
		}

		$show   = self::show();
		$find   = self::asked( self::ARG_FIND );
		$narrow = self::narrowed( $show );
		$state  = self::list_state( $show, get_current_user_id() );
		$rows   = self::ordered( self::picked( $show, $find, $narrow ), $state );
		$page   = WPCPM_List_State::slice( $rows, $state );

		$to      = static function ( string $words, array $by, array $list_args ) use ( $show ): string {
			return self::address( $show, $words, $by, $list_args );
		};
		$link    = static function ( array $list_args ) use ( $to, $find, $narrow ): string {
			return $to( $find, $narrow, $list_args );
		};
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$without = static function ( string $key ) use ( $to, $find, $narrow, $first ): string {
			return 'find' === $key ? $to( '', $narrow, $first ) : $to( $find, array_merge( $narrow, array( $key => '' ) ), $first );
		};
		$fields  = self::fields( $show, $find, $narrow );

		self::render_head( (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		self::render_bar( $show, $find, $narrow, $fields, $state );
		echo WPCPM_UI::chosen( $fields, $without, $to( '', array_fill_keys( array_keys( $narrow ), '' ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() === $rows ) {
			$none = '' === $find . implode( '', $narrow ) ? __( 'No agreement is in this list.', 'wpcredits-program-manager' ) : __( 'No school matches.', 'wpcredits-program-manager' );
			$none = self::MISSING === $show && '' === $find . implode( '', $narrow ) ? __( 'Every Confirmed school has its agreement recorded.', 'wpcredits-program-manager' ) : $none;

			echo WPCPM_UI::none_found( $none, $fields, self::tabs()[ $show ], self::elsewhere( $show, $find, $narrow ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().
		} else {
			echo WPCPM_UI::list_head( WPCPM_Institution_Talks_View::count_words( array_column( $rows, 'one' ) ), self::file_form( $show, $find, $narrow, $state, $page ), self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in file_form().
			self::render_list( $page['rows'], $show, $state, $page, $link );
		}

		self::render_template();
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every school of the site's list with its agreement, read once for the request.
	 *
	 * @return array<string, array> Record ID => `key`, `one` (the school as Partnerships holds it), `summary`
	 *                              (`WPCPM_Institution_Agreement::summaries()`), `sides` (the two sides that disagree, or
	 *                              null) and `in` (the sets it is in).
	 */
	private static function read(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}

		self::$rows = array();
		$schools    = array_filter( WPCPM_Institution_Talks_View::facts(), array( 'WPCPM_Mentors_Sync', 'is_record_id' ), ARRAY_FILTER_USE_KEY );
		$summaries  = WPCPM_Institution_Agreement::summaries( array_map( 'strval', array_keys( $schools ) ) );
		$differ     = WPCPM_Institution_Agreement::discrepancies();
		$open       = in_array( 'Confirmed', (array) WPCPM_Settings::get_value( 'institution_active_stages' ), true );

		foreach ( $schools as $key => $one ) {
			$key     = (string) $key;
			$summary = $summaries[ $key ];
			$state   = (string) $summary['state'];
			$force   = in_array( $state, WPCPM_Institution_Agreement::SETTLED_STATES, true );
			$in      = array();

			if ( $force ) {
				$in[] = self::FORCE;
			} elseif ( 'Confirmed' === trim( (string) $one['stage'] ) ) {
				$in[] = self::MISSING;
			}

			if ( ! $force && WPCPM_Institution_Agreement::SUMMARY_SUBMITTED !== $state && $summary['revoked_id'] > 0 ) {
				$in[] = self::REVOKED;
			}

			$sides = $differ[ $key ] ?? null;

			// Accepted, and the row the lock reads never took it: a Confirmed school is shut out, and no stored row is
			// there to disagree. At another stage nobody at the school works on the site, and while Confirmed is no active
			// stage the check closes every school at it.
			if ( null === $sides && $force && $open && 'Confirmed' === trim( (string) $one['stage'] ) && ! WPCPM_Institution_Agreement::is_settled( $key ) ) {
				$sides = array(
					'site_state'      => $state,
					'airtable_status' => (string) $summary['airtable_status'],
				);

				// The list has the agreement, and only what opens the school's pages is missing: the check writes it again.
				$listed = (string) WPCPM_Institutions_Index::rebuild_block( (array) WPCPM_Institutions_Index::row( $key ), '' )['status'];

				if ( null === WPCPM_Institution_Agreement::option( $key ) && WPCPM_Institution_Agreement::status_settles( $listed ) ) {
					$sides['airtable_status'] = $listed;
					$sides['lost']            = true;
				}
			}

			if ( null !== $sides ) {
				$in[] = self::DIFFER;
			}

			self::$rows[ $key ] = array(
				'key'     => $key,
				'one'     => $one,
				'summary' => $summary,
				'sides'   => $sides,
				'in'      => $in,
			);
		}

		return self::$rows;
	}

	/**
	 * How many of the program's schools each set holds: no test school, whatever the reader chose.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		$out = array_fill_keys( self::SHOW, 0 );

		foreach ( self::read() as $row ) {
			if ( WPCPM_Institution_Talks_View::is_test( $row['one'] ) ) {
				continue;
			}

			foreach ( $row['in'] as $set ) {
				++$out[ $set ];
			}
		}

		return $out;
	}

	/**
	 * The schools of a set that the choices leave, by name. Find, the Administrator and the country narrow as they do in
	 * Partnerships (`WPCPM_Institution_Talks_View::rows()`), so one choice holds the same schools in both.
	 *
	 * @param string   $show   One of `SHOW`.
	 * @param string   $find   Words to find, or ''.
	 * @param string[] $narrow `admin`, `country` and `version`, each '' or left out for none.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find, array $narrow ): array {
		$held    = array_filter(
			self::read(),
			static function ( array $row ) use ( $show ): bool {
				return in_array( $show, $row['in'], true );
			}
		);
		$version = (string) ( $narrow['version'] ?? '' );
		$kept    = WPCPM_Institution_Talks_View::rows(
			array_column( $held, 'one' ),
			WPCPM_Institution_Talks_View::ALL,
			0,
			$find,
			array(
				'admin'   => (string) ( $narrow['admin'] ?? '' ),
				'country' => (string) ( $narrow['country'] ?? '' ),
			)
		);
		$out     = array();

		foreach ( $kept as $one ) {
			$row = $held[ (string) $one['key'] ];

			if ( '' === $version || ( self::NONE === $version ? '' : $version ) === $row['summary']['template_version'] ) {
				$out[] = $row;
			}
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				$by = strcmp( self::fold( self::name_of( $a ) ), self::fold( self::name_of( $b ) ) );

				return 0 !== $by ? $by : strcmp( $a['key'], $b['key'] );
			}
		);

		return $out;
	}

	/**
	 * The rows in the order asked. They come by name, and rows the sort holds equal stay so, both ways; a value not
	 * recorded comes last, both ways.
	 *
	 * @param array[] $rows  `picked()`.
	 * @param array   $state `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $rows, array $state ): array {
		$words = static function ( string $value ) {
			return '' === $value ? null : self::fold( $value );
		};

		return WPCPM_List_State::order(
			$rows,
			$state,
			array(
				'school'  => static function ( array $row ) {
					return self::fold( self::name_of( $row ) );
				},
				'country' => static function ( array $row ) use ( $words ) {
					return $words( trim( (string) $row['one']['country_name'] ) );
				},
				'day'     => static function ( array $row ) {
					$day = self::day_of( $row );

					return '' === $day ? null : $day;
				},
				'version' => static function ( array $row ) use ( $words ) {
					return $words( (string) $row['summary']['template_version'] );
				},
			)
		);
	}

	/**
	 * The day an agreement was accepted, or, of one not in force, the day it was revoked.
	 *
	 * @param array $row A row of `read()`.
	 * @return string `Y-m-d`, or '' for none recorded.
	 */
	private static function day_of( array $row ): string {
		if ( self::in_force( $row ) ) {
			return (string) $row['summary']['accepted_at'];
		}

		$at = $row['summary']['revoked_id'] > 0 ? (int) WPCPM_Institution_Agreement::revoked_facts( $row['summary']['revoked_id'] )['at'] : 0;

		return $at > 0 ? (string) wp_date( 'Y-m-d', $at ) : '';
	}

	/**
	 * Whether a school's agreement is in force.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function in_force( array $row ): bool {
		return in_array( self::FORCE, $row['in'], true );
	}

	/**
	 * Where a school's agreement stands, in words.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function words_of( array $row ): string {
		$state = (string) $row['summary']['state'];

		if ( WPCPM_Institution_Agreement::SUMMARY_ON_FILE === $state ) {
			return __( 'Recorded on file', 'wpcredits-program-manager' );
		}

		return WPCPM_Institution_Agreement::SUMMARY_ACCEPTED === $state ? __( 'Accepted on the site', 'wpcredits-program-manager' ) : (string) WPCPM_Institution_Agreement::summary_label( $state );
	}

	/**
	 * Where an agreement that is not in force stands, as a tag (1.123.145): amber waits for the program's review, red was
	 * returned or revoked, and grey has not reached the program yet.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function state_tag( array $row ): string {
		$tones = array(
			WPCPM_Institution_Agreement::SUMMARY_SUBMITTED => 'amber',
			WPCPM_Institution_Agreement::SUMMARY_RETURNED  => 'red',
			WPCPM_Institution_Agreement::SUMMARY_REVOKED   => 'red',
		);

		return WPCPM_UI::tag( self::words_of( $row ), $tones[ (string) $row['summary']['state'] ] ?? '' );
	}

	/**
	 * A school's name, its key when it has none.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function name_of( array $row ): string {
		$name = trim( (string) $row['one']['name'] );

		return '' !== $name ? $name : $row['key'];
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param string $text Words.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( trim( $text ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The set asked for; the first when none or an unknown one is.
	 *
	 * @return string
	 */
	private static function show(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : self::MISSING;
	}

	/**
	 * A GET argument, a view to read, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below.
		return trim( sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) );
	}

	/**
	 * The narrowing asked for. The template version is one only for the agreements in force, which alone have its field.
	 *
	 * @param string $show The set shown.
	 * @return string[] `admin`, `country` and `version`, each '' for none asked.
	 */
	private static function narrowed( string $show ): array {
		return array(
			'admin'   => self::asked( self::ARG_ADMIN ),
			'country' => self::asked( self::ARG_COUNTRY ),
			'version' => self::FORCE === $show ? self::asked( self::ARG_VERSION ) : '',
		);
	}

	/**
	 * What a set sorts by, each with its heading and what it holds; the first is the one it opens with.
	 *
	 * @param string $show The set.
	 * @return array[] A sort's key => the column's name, then 'text' or 'date'.
	 */
	private static function sorts( string $show ): array {
		$out = array(
			'school'  => array( __( 'School', 'wpcredits-program-manager' ), 'text' ),
			'country' => array( __( 'Country', 'wpcredits-program-manager' ), 'text' ),
		);

		if ( self::FORCE === $show ) {
			$out['day']     = array( __( 'Accepted on', 'wpcredits-program-manager' ), 'date' );
			$out['version'] = array( __( 'Template version', 'wpcredits-program-manager' ), 'text' );
		} elseif ( self::REVOKED === $show ) {
			$out['day'] = array( __( 'Revoked on', 'wpcredits-program-manager' ), 'date' );
		}

		return $out;
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address.
	 *
	 * @param string $show    The set shown.
	 * @param int    $user_id The reader whose rows a page are read and kept; 0 for nobody (the file).
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( string $show, int $user_id ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts( $show ) ), 'school', 'asc', null, $user_id );
	}

	/**
	 * The view's address with some arguments.
	 *
	 * @param array $args Arguments to set; '' leaves one out.
	 * @return string Not escaped.
	 */
	private static function url( array $args ): string {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $args );
	}

	/**
	 * The address of the list with a reader's choices, in one order everywhere: the set (left out when it is the first),
	 * the search, the narrowing, then the sort, the page and the rows.
	 *
	 * @param string   $show      The set shown.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`; one left out is not asked.
	 * @param array    $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find = '', array $narrow = array(), array $list_args = array() ): string {
		return self::url(
			array(
				self::ARG_SHOW    => self::MISSING === $show ? '' : $show,
				self::ARG_FIND    => $find,
				self::ARG_ADMIN   => (string) ( $narrow['admin'] ?? '' ),
				self::ARG_COUNTRY => (string) ( $narrow['country'] ?? '' ),
				self::ARG_VERSION => self::FORCE === $show ? (string) ( $narrow['version'] ?? '' ) : '',
			) + $list_args
		);
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list as a CSV file: the schools the address's choices leave, in its order, every page.
	 *
	 * In this order, before anything is read: the nonce, the capability, then the mode.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! self::shown() ) {
			wp_die( esc_html__( 'Agreements are listed here only once the site keeps the record of institutions.', 'wpcredits-program-manager' ), 403 );
		}

		$show = self::show();
		$body = WPCPM_Institution_Export::csv( self::matrix( self::ordered( self::picked( $show, self::asked( self::ARG_FIND ), self::narrowed( $show ) ), self::list_state( $show, 0 ) ) ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="agreements-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; escaping it as HTML would corrupt every cell holding an ampersand or a quotation mark.
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the headings, then a row for each school. No contact and no note: the seven columns below and
	 * nothing else. What is not recorded is an empty cell; a test school says it is one.
	 *
	 * @param array[] $rows Rows of `read()`, in the order to write them.
	 * @return array[] Rows of cells.
	 */
	private static function matrix( array $rows ): array {
		$out = array(
			array(
				__( 'School', 'wpcredits-program-manager' ),
				__( 'Country', 'wpcredits-program-manager' ),
				__( 'Administrator', 'wpcredits-program-manager' ),
				__( 'Stage', 'wpcredits-program-manager' ),
				__( 'Agreement', 'wpcredits-program-manager' ),
				__( 'Since', 'wpcredits-program-manager' ),
				__( 'Template version', 'wpcredits-program-manager' ),
			),
		);

		foreach ( $rows as $row ) {
			$name  = self::name_of( $row );
			$out[] = array(
				WPCPM_Institution_Talks_View::is_test( $row['one'] ) ? WPCPM_Test_Institutions::labeled( $name ) : $name,
				trim( (string) $row['one']['country_name'] ),
				WPCPM_Institution_Assignment::label( WPCPM_Institution_Talks_View::assignee_of( $row['one'] ) ),
				trim( (string) $row['one']['stage'] ),
				self::words_of( $row ),
				self::day_of( $row ),
				(string) $row['summary']['template_version'],
			);
		}

		return $out;
	}

	/**
	 * The form that asks for the list as a CSV file: one GET form to admin-post.php with the list's choices, and neither
	 * the page nor the rows, for the file holds every page.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @param array    $state  `list_state()`.
	 * @param array    $page   `WPCPM_List_State::slice()`.
	 * @return string Escaped markup.
	 */
	private static function file_form( string $show, string $find, array $narrow, array $state, array $page ): string {
		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( array(
			'action'               => self::ACTION_CSV,
			self::ARG_SHOW         => $show,
			self::ARG_FIND         => $find,
			self::ARG_ADMIN        => $narrow['admin'],
			self::ARG_COUNTRY      => $narrow['country'],
			self::ARG_VERSION      => $narrow['version'],
			self::PREFIX . '_sort' => $state['sort'],
			self::PREFIX . '_dir'  => $state['dir'],
		) as $name => $value ) {
			$out .= '' === (string) $value ? '' : sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title, and how many agreements are in force and how many are missing.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( string $page_name ): void {
		$counts = self::counts();
		/* translators: %s: how many agreements are in force. */
		$force = sprintf( _n( '%s agreement is in force.', '%s agreements are in force.', $counts[ self::FORCE ], 'wpcredits-program-manager' ), number_format_i18n( $counts[ self::FORCE ] ) );
		$none  = 0 === $counts[ self::MISSING ]
			? __( 'Every Confirmed school has one.', 'wpcredits-program-manager' )
			/* translators: %s: how many schools at the stage Confirmed have no agreement in force. */
			: sprintf( _n( '%s Confirmed school has none in force.', '%s Confirmed schools have none in force.', $counts[ self::MISSING ], 'wpcredits-program-manager' ), number_format_i18n( $counts[ self::MISSING ] ) );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%1$s</p><p class="wpcpm-head__lede">%2$s %3$s</p>', esc_html__( 'Agreements', 'wpcredits-program-manager' ), esc_html( $force . ' ' . $none ), WPCPM_Settings_View::link( 'who-is-emailed', __( 'Change when a reminder goes out', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in link().
		echo '</div></header>';
	}

	/**
	 * What a set is for, in one line beside its count: what to do with it, or why its schools are here.
	 *
	 * @param string $show The set.
	 * @return string '' for the agreements in force.
	 */
	private static function purpose( string $show ): string {
		switch ( $show ) {
			case self::MISSING:
				return __( 'None of these has an agreement in force. The button beside each school says what to do.', 'wpcredits-program-manager' );
			case self::REVOKED:
				return __( 'Nothing newer is accepted or waiting for review.', 'wpcredits-program-manager' );
			case self::DIFFER:
				return __( 'The agreement and the site\'s list of institutions say different things. The school is locked until they agree.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			self::MISSING => __( 'None in force', 'wpcredits-program-manager' ),
			self::FORCE   => __( 'In force', 'wpcredits-program-manager' ),
			self::REVOKED => __( 'Revoked', 'wpcredits-program-manager' ),
			self::DIFFER  => __( 'Do not match', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the fields that narrow, in one GET form with one button.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @param array[]  $fields `fields()`.
	 * @param array    $state  `list_state()`.
	 */
	private static function render_bar( string $show, string $find, array $narrow, array $fields, array $state ): void {
		$counts = self::counts();
		$items  = array();

		foreach ( self::tabs() as $key => $label ) {
			// Offered only while something is in it: on a sound site nothing ever is.
			if ( self::DIFFER === $key && $show !== $key && array() === self::picked( $key, '', array() ) ) {
				continue;
			}

			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				// Another set starts at its first page, sorted as it opens: the sets do not have the same columns. The
				// rows a page are the reader's own, kept with their account.
				'href'    => self::address( $key, $find, $narrow ),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-agreements-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts( $show ),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, an Administrator, a country and, for the agreements in force, the template
	 * version. The countries and the versions are the ones the set's schools hold.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( string $show, string $find, array $narrow ): array {
		$all      = array( '' => __( 'All', 'wpcredits-program-manager' ) );
		$none     = array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) );
		$lands    = array();
		$versions = array();

		foreach ( self::picked( $show, '', array() ) as $row ) {
			$land    = trim( (string) $row['one']['country_name'] );
			$version = (string) $row['summary']['template_version'];

			if ( '' !== $land ) {
				$lands[ $land ] = $land;
			}

			if ( '' !== $version ) {
				$versions[ $version ] = $version;
			}
		}

		uasort(
			$lands,
			static function ( string $a, string $b ): int {
				$by = strcmp( self::fold( $a ), self::fold( $b ) );

				return 0 !== $by ? $by : strcmp( $a, $b );
			}
		);
		krsort( $versions, SORT_STRING );

		$out = array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-agreements-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a school', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-agreements-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => WPCPM_Institution_Talks_View::administrators( $all[''], get_current_user_id() ),
				'value'   => $narrow['admin'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-agreements-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $all + $lands + $none,
				'value'   => $narrow['country'],
			),
		);

		if ( self::FORCE === $show ) {
			$out[] = array(
				'key'     => 'version',
				'id'      => 'wpcpm-agreements-version',
				'name'    => self::ARG_VERSION,
				'label'   => __( 'Template version', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $all + $versions + $none,
				'value'   => $narrow['version'],
			);
		}

		return $out;
	}

	/**
	 * The columns of a set's table.
	 *
	 * @param string $show The set.
	 * @return array[] As `WPCPM_List_State::columns()` takes them, by key.
	 */
	private static function columns( string $show ): array {
		$text = static function ( string $key, string $label, string $sorts = '', string $kind = 'text' ): array {
			return array(
				'key'   => $key,
				'label' => $label,
				'kind'  => $kind,
				'sorts' => $sorts,
			);
		};
		$out  = array(
			'school'  => array( 'header' => 'row' ) + $text( 'school', __( 'School', 'wpcredits-program-manager' ), 'school' ),
			'country' => $text( 'country', __( 'Country', 'wpcredits-program-manager' ), 'country' ),
		);

		if ( self::MISSING === $show ) {
			$out['admin'] = $text( 'admin', __( 'Administrator', 'wpcredits-program-manager' ) );
			$out['state'] = $text( 'state', __( 'Agreement', 'wpcredits-program-manager' ) );
		} elseif ( self::FORCE === $show ) {
			$out['day']     = $text( 'day', __( 'Accepted on', 'wpcredits-program-manager' ), 'day', 'date' );
			$out['state']   = $text( 'state', __( 'Agreement', 'wpcredits-program-manager' ) );
			$out['version'] = $text( 'version', __( 'Template version', 'wpcredits-program-manager' ), 'version' );
		} elseif ( self::REVOKED === $show ) {
			$out['day']  = $text( 'day', __( 'Revoked on', 'wpcredits-program-manager' ), 'day', 'date' );
			$out['note'] = $text( 'note', __( 'Why', 'wpcredits-program-manager' ) );
		} else {
			$out['site'] = $text( 'site', __( 'Its own record', 'wpcredits-program-manager' ) );
			$out['list'] = $text( 'list', __( 'In the site\'s list', 'wpcredits-program-manager' ) );

			return $out;
		}

		$out['action'] = $text( 'action', '', '', 'action' );

		return $out;
	}

	/**
	 * The table, a school a row, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param string   $show    The set shown.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, string $show, array $state, array $page, callable $address ): void {
		$columns = WPCPM_List_State::columns( self::columns( $show ), $state, $address );
		$out     = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Agreements', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$cells = self::cells( $row, $show );
			$out  .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$out .= null === $cells[ $key ] ? WPCPM_UI::cell( $column, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$out .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Agreements, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in cells().
	}

	/**
	 * One school's cells.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $show The set shown.
	 * @return array<string, string|null> A column's key => escaped markup, null for a value not recorded.
	 */
	private static function cells( array $row, string $show ): array {
		$name  = self::name_of( $row );
		$land  = trim( (string) $row['one']['country_name'] );
		$admin = WPCPM_Institution_Assignment::label( WPCPM_Institution_Talks_View::assignee_of( $row['one'] ) );
		$day   = self::day_of( $row );
		$facts = self::REVOKED === $show ? WPCPM_Institution_Agreement::revoked_facts( $row['summary']['revoked_id'] ) : array( 'note' => '' );
		$block = self::REVOKED === $show ? self::block_of( $row ) : '';
		$note  = '' !== $facts['note'] ? WPCPM_UI::breakable( self::short( $facts['note'] ) ) : '';
		$sides = is_array( $row['sides'] ) ? $row['sides'] : array();

		return array(
			'school'  => '<a href="' . esc_url( self::opened( $row['key'], $show ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>' . WPCPM_Test_Institutions::mark( trim( (string) $row['one']['name'] ), WPCPM_Test_Institutions::MARK_DASHBOARD ),
			'country' => '' !== $land ? WPCPM_UI::breakable( $land ) : null,
			'admin'   => WPCPM_UI::breakable( '' !== $admin ? $admin : __( 'Not assigned', 'wpcredits-program-manager' ) ),
			// Every agreement in force is in force: that list's column says how each came to be, in plain words.
			'state'   => self::in_force( $row ) ? esc_html( self::words_of( $row ) ) : self::state_tag( $row ),
			'day'     => '' !== $day ? WPCPM_UI::whole( WPCPM_Dates::day( $day ) ) : null,
			'version' => '' !== $row['summary']['template_version'] ? WPCPM_UI::whole( $row['summary']['template_version'] ) : null,
			'note'    => '' === $note . $block ? null : $note . ( '' !== $block ? WPCPM_UI::cell_sub( $block ) : '' ),
			'site'    => esc_html( self::side_words( (string) ( $sides['site_state'] ?? '' ), true ) ),
			'list'    => esc_html( self::side_words( (string) ( $sides['airtable_status'] ?? '' ), false ) ) . ( empty( $sides['lost'] ) ? '' : WPCPM_UI::cell_sub( self::lost_words() ) ),
			'action'  => self::action( $row, $show, $name, $block ),
		);
	}

	/**
	 * What to do about a school, as the row's link: record its agreement or read the copy it sent, revoke, reinstate.
	 *
	 * @param array  $row   A row of `read()`.
	 * @param string $show  The set shown.
	 * @param string $name  The school's name, for a screen reader.
	 * @param string $block Why its agreement cannot be reinstated, or ''.
	 * @return string Escaped markup; '' for nothing.
	 */
	private static function action( array $row, string $show, string $name, string $block ): string {
		$state = (string) $row['summary']['state'];
		$href  = self::opened( $row['key'], $show );

		if ( self::FORCE === $show ) {
			$label = __( 'Revoke', 'wpcredits-program-manager' );
		} elseif ( self::REVOKED === $show ) {
			// The program may hold a new signed copy, so the school's page here offers both.
			$label = '' === $block ? __( 'Record or reinstate', 'wpcredits-program-manager' ) : '';
		} elseif ( WPCPM_Institution_Agreement::SUMMARY_REVOKED === $state && '' === $block ) {
			$label = __( 'Record or reinstate', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Institution_Agreement::SUMMARY_SUBMITTED === $state ) {
			$label = __( 'Review', 'wpcredits-program-manager' );
			$href  = (string) WPCPM_Administrators_Dashboard::card_url( 'agreements' );
		} else {
			$label = __( 'Record the agreement', 'wpcredits-program-manager' );
			$href  = self::own_page( $row['key'] );
		}

		if ( '' === $label || '' === $href ) {
			return '';
		}

		return WPCPM_UI::button(
			array(
				'label'   => $label,
				'kind'    => 'quiet',
				'href'    => $href,
				'context' => $name,
				'side'    => 'front',
			)
		);
	}

	/**
	 * Why a school's revoked agreement cannot be reinstated now, or ''.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function block_of( array $row ): string {
		$block = WPCPM_Institution_Agreement::reinstate_block( $row['key'] );

		return '' !== $block['reason'] ? WPCPM_Institution_Agreement::reinstate_blocked_line( $block ) : '';
	}

	/**
	 * One side of two that disagree, in words.
	 *
	 * @param string $value What it holds.
	 * @param bool   $site  True for the agreement's own record, whose values are the summary's states.
	 * @return string
	 */
	private static function side_words( string $value, bool $site ): string {
		if ( '' === $value ) {
			return $site ? __( '(nothing recorded)', 'wpcredits-program-manager' ) : __( '(empty)', 'wpcredits-program-manager' );
		}

		return $site ? (string) WPCPM_Institution_Agreement::summary_label( $value ) : $value;
	}

	/**
	 * What to do when the agreement and the list agree and the school is locked all the same.
	 *
	 * @return string
	 */
	private static function lost_words(): string {
		return __( 'The school\'s access is missing. Run the Institutions check in Settings, on Site checks.', 'wpcredits-program-manager' );
	}

	/**
	 * A note's first words, for a row; the school's page has the whole.
	 *
	 * @param string $note The note.
	 * @return string At most 160 characters, cut at a space, with "..." when cut.
	 */
	private static function short( string $note ): string {
		$note = trim( (string) preg_replace( '/\s+/u', ' ', $note ) );

		if ( 1 !== preg_match( '/^(.{1,160})(?=\s)/us', $note, $cut ) || ! preg_match( '/^.{161}/us', $note ) ) {
			return $note;
		}

		return $cut[1] . '...';
	}

	/**
	 * A school's own Agreement page: at the form an agreement is recorded with, or, for one in force, at its top.
	 *
	 * @param string $record The school.
	 * @param bool   $force  Whether its agreement is in force, when the page has no such form.
	 * @return string Not escaped; '' while there is no such page.
	 */
	private static function own_page( string $record, bool $force = false ): string {
		return (string) WPCPM_Institutions_Dashboard::card_url( 'agreement', $record, $force ? WPCPM_Institution_Panel::ANCHOR : WPCPM_Institution_Panel::RECORD_ANCHOR );
	}

	/*
	 * One school
	 * --------------------------------------------------------------------
	 */

	/**
	 * One school's agreement: the head with the school's name and the way back to its list, what stands, and the press
	 * that revokes it or reinstates it.
	 *
	 * @param string $record What was asked for.
	 * @param array  $frame  What `render()` was given.
	 */
	private static function render_school( string $record, array $frame ): void {
		$row = self::read()[ $record ] ?? null;

		$head = WPCPM_UI::record_head(
			array(
				'page_name' => (string) $frame['page_name'],
				'back'      => array(
					'label' => __( 'Agreements', 'wpcredits-program-manager' ),
					'href'  => self::way_back( $row ),
				),
				'name'      => null !== $row ? self::name_of( $row ) : __( 'Agreements', 'wpcredits-program-manager' ),
				'lede'      => null !== $row ? __( 'Its Collaboration Agreement.', 'wpcredits-program-manager' ) : __( 'This school is not in the site\'s list of institutions.', 'wpcredits-program-manager' ),
			)
		);

		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::record_head().

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( null === $row ) {
			return;
		}

		echo WPCPM_Presence::line( 'school', $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Presence::line().
		echo WPCPM_UI::item_open( 'wpcpm-agreement' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		self::render_facts( $row );
		self::render_decide( $row );
		echo '</article>';
	}

	/**
	 * Where the way back leads: the set the school was opened from, as the reader left it, while the school is still in
	 * it, else the first set it is in.
	 *
	 * @param array|null $row A row of `read()`, or null.
	 * @return string Not escaped.
	 */
	private static function way_back( ?array $row ): string {
		$sets = null !== $row ? $row['in'] : array();
		$from = self::asked( self::ARG_SHOW );
		$from = '' !== $from ? $from : self::MISSING;

		return in_array( $from, $sets, true )
			? WPCPM_List_State::address( self::address( $from ), self::chosen() )
			: self::address( $sets[0] ?? self::MISSING );
	}

	/**
	 * What stands, as a key and value table.
	 *
	 * @param array $row A row of `read()`.
	 */
	private static function render_facts( array $row ): void {
		$force = self::in_force( $row );
		$day   = self::day_of( $row );
		$stage = trim( (string) $row['one']['stage'] );
		$own   = self::own_page( $row['key'], $force );
		$state = $force ? WPCPM_UI::tag( __( 'In force', 'wpcredits-program-manager' ), 'green' ) . WPCPM_UI::cell_sub( self::words_of( $row ) ) : self::state_tag( $row );
		$facts = array( array( __( 'Agreement', 'wpcredits-program-manager' ), $state ) );

		if ( '' !== $day ) {
			$facts[] = array( $force ? __( 'Accepted on', 'wpcredits-program-manager' ) : __( 'Revoked on', 'wpcredits-program-manager' ), WPCPM_UI::whole( WPCPM_Dates::day( $day ) ) );
		}

		if ( ! $force && $row['summary']['revoked_id'] > 0 ) {
			$note    = WPCPM_Institution_Agreement::revoked_facts( $row['summary']['revoked_id'] )['note'];
			$facts[] = array( __( 'Why it was revoked', 'wpcredits-program-manager' ), '' !== $note ? nl2br( WPCPM_UI::breakable( $note ) ) : esc_html__( 'Not recorded', 'wpcredits-program-manager' ) );
		}

		if ( $force ) {
			$version = (string) $row['summary']['template_version'];
			$facts[] = array( __( 'Template version', 'wpcredits-program-manager' ), '' !== $version ? WPCPM_UI::whole( $version ) : esc_html__( 'Not recorded', 'wpcredits-program-manager' ) );
		}

		if ( is_array( $row['sides'] ) ) {
			$facts[] = array( __( 'In the site\'s list', 'wpcredits-program-manager' ), esc_html( self::side_words( (string) $row['sides']['airtable_status'], false ) ) . WPCPM_UI::cell_sub( empty( $row['sides']['lost'] ) ? __( 'It says something else than the agreement does. The school is locked until they agree.', 'wpcredits-program-manager' ) : self::lost_words() ) );
		}

		$facts[] = array( __( 'Stage', 'wpcredits-program-manager' ), '' !== $stage ? WPCPM_UI::breakable( $stage ) : esc_html__( 'No stage', 'wpcredits-program-manager' ) );

		if ( '' !== $own ) {
			$facts[] = array(
				$force ? __( 'Documents', 'wpcredits-program-manager' ) : __( 'A new agreement', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $own ) . '">' . esc_html( $force ? __( 'Open its Agreement page', 'wpcredits-program-manager' ) : __( 'Record it on its Agreement page', 'wpcredits-program-manager' ) ) . '</a>',
			);
		}

		self::render_pairs( $facts, __( 'What stands', 'wpcredits-program-manager' ), true );
	}

	/**
	 * A key and value table.
	 *
	 * @param array[] $pairs   Each: the label, then the value as escaped markup.
	 * @param string  $caption The table's name for a screen reader.
	 * @param bool    $two     Whether the pairs may stand on two columns where there is room (1.123.145).
	 */
	private static function render_pairs( array $pairs, string $caption, bool $two = false ): void {
		$label = array(
			'key'    => 'label',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$value = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'text',
		);
		$out   = WPCPM_UI::table_open(
			array(),
			array(
				'keyvalue' => true,
				'two'      => $two,
				'caption'  => $caption,
			)
		);

		foreach ( $pairs as $pair ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $pair[0] ) ) . WPCPM_UI::cell( $value, $pair[1] ) . WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here, by the caller and in the parts.
	}

	/**
	 * The one press a school's agreement has: Revoke, with the note its members receive, while it is in force; Reinstate
	 * while it is revoked and its stage allows it, else the line that says why not.
	 *
	 * @param array $row A row of `read()`.
	 */
	private static function render_decide( array $row ): void {
		$name = self::name_of( $row );
		$says = '';

		if ( self::in_force( $row ) && (int) $row['summary']['agreement_id'] > 0 ) {
			$post_id  = (int) $row['summary']['agreement_id'];
			$kept     = WPCPM_Institution_Agreement::kept_revoke_note( $post_id );
			$decision = array(
				'key'           => 'revoke',
				'label'         => __( 'Revoke this agreement', 'wpcredits-program-manager' ),
				'kind'          => 'danger',
				'fields'        => WPCPM_UI::field(
					array(
						'id'    => 'wpcpm-revoke-note-' . $post_id,
						'name'  => 'wpcpm_agreement_note',
						'label' => WPCPM_Institution_Panel::revoke_label(),
						'hint'  => __( 'Every member of this institution receives this note by email.', 'wpcredits-program-manager' ),
						'need'  => 'required',
						'type'  => 'textarea',
						'rows'  => 4,
						'value' => is_string( $kept ) ? $kept : '',
						'attrs' => array(
							'minlength' => WPCPM_Institution_Agreement::MIN_NOTE,
							'maxlength' => WPCPM_Institution_Agreement::MAX_NOTE,
						),
					)
				),
				'confirm_label' => __( 'Revoke it with this note', 'wpcredits-program-manager' ),
				'confirm'       => sprintf(
					/* translators: %s: the institution's name. */
					__( 'Revoke the agreement with %s? Its members keep their accounts, its representatives see only the Overview and the Agreement, its tutors see no page, pending invitations are canceled, and every member receives your note by email.', 'wpcredits-program-manager' ),
					$name
				),
				'open'          => is_string( $kept ),
			) + self::form( WPCPM_Institution_Agreement::ACTION_REVOKE, $post_id, $row['key'], __( 'Revoking', 'wpcredits-program-manager' ) );
		} elseif ( in_array( self::REVOKED, $row['in'], true ) ) {
			$post_id = (int) $row['summary']['revoked_id'];
			$block   = self::block_of( $row );

			if ( '' !== $block ) {
				echo WPCPM_UI::note( $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::note().

				return;
			}

			$says     = __( 'This puts the agreement back in force at once and emails everybody with an account at the institution.', 'wpcredits-program-manager' );
			$decision = array(
				'key'     => 'reinstate',
				'label'   => __( 'Reinstate this agreement', 'wpcredits-program-manager' ),
				'kind'    => 'primary',
				'confirm' => WPCPM_Institution_Agreement::reinstate_question( $name ),
			) + self::form( WPCPM_Institution_Agreement::ACTION_REINSTATE, $post_id, $row['key'], __( 'Reinstating', 'wpcredits-program-manager' ) );
		} else {
			return;
		}

		$area = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-agreement-' . $post_id,
				'level'     => 'h2',
				'side'      => 'front',
				'says'      => $says,
				'decisions' => array( $decision ),
			)
		);

		echo $area; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide() and WPCPM_UI::field().
	}

	/**
	 * What every press posts: its handler's own fields, and the way back to this school.
	 *
	 * @param string $action  The handler's action.
	 * @param int    $post_id The document.
	 * @param string $record  The school.
	 * @param string $busy    What the button says while the press is on its way.
	 * @return array `form_attrs` and `hidden`, as `WPCPM_UI::decide()` takes them.
	 */
	private static function form( string $action, int $post_id, string $record, string $busy ): array {
		return array(
			'form_attrs' => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
				'data-wpcpm-busy' => $busy,
			),
			'hidden'     => static function () use ( $action, $post_id, $record ) {
				echo WPCPM_UI::nonce( $action . '_' . $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
				printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
				printf( '<input type="hidden" name="wpcpm_agreement_post" value="%d" />', (int) $post_id );
				WPCPM_Return::view_field( self::VIEW, $record );
			},
		);
	}

	/*
	 * The template
	 * --------------------------------------------------------------------
	 */

	/**
	 * The template the site generates an agreement from, folded: its version, the day it was copied from the program's
	 * Doc, the Doc, and how many agreements in force were signed against each version.
	 */
	private static function render_template(): void {
		$phrases = array();
		$tables  = array();
		$doc     = (string) WPCPM_Settings::get_value( 'agreement_doc_url', '' );

		$languages = WPCPM_Agreement_Template::languages();

		foreach ( $languages as $language ) {
			$template = WPCPM_Agreement_Template::load( $language );
			// Named only when there is more than one to tell apart.
			$named = count( $languages ) > 1 ? array( array( __( 'Language', 'wpcredits-program-manager' ), esc_html( $language ) ) ) : array();

			if ( is_wp_error( $template ) ) {
				$tables[] = array_merge( $named, array( array( __( 'Problem', 'wpcredits-program-manager' ), esc_html( $template->get_error_message() ) ) ) );
				continue;
			}

			$version = WPCPM_Agreement_Template::version( $template );
			$source  = trim( (string) ( $template['source'] ?? '' ) );
			/* translators: %s: the template's version, a date. */
			$phrases[] = sprintf( __( 'version %s', 'wpcredits-program-manager' ), $version );
			$tables[]  = array_merge(
				$named,
				array(
					array( __( 'Version', 'wpcredits-program-manager' ), WPCPM_UI::whole( $version ) ),
					array( __( 'Copied from the Doc on', 'wpcredits-program-manager' ), esc_html( WPCPM_Dates::day( (string) ( $template['read'] ?? '' ) ) ) ),
					array( __( 'Source', 'wpcredits-program-manager' ), WPCPM_UI::breakable( $source ) . ( '' !== $doc ? ' <a href="' . esc_url( $doc ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the Doc', 'wpcredits-program-manager' ) . '</a>' : '' ) ),
				)
			);
		}

		printf( '<section class="wpcpm-ui-fold-card" id="%s"><details class="wpcpm-ui-fold"><summary class="wpcpm-ui-fold__head">', esc_attr( self::TEMPLATE ) );
		$head = WPCPM_UI::fold_head(
			array(
				'size'   => 'card',
				'title'  => __( 'Agreement template', 'wpcredits-program-manager' ),
				'phrase' => implode( ', ', $phrases ),
			)
		);
		echo $head . '</summary><div class="wpcpm-ui-fold__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_head().

		if ( array() === $tables ) {
			echo WPCPM_UI::intro( __( 'No agreement template file was found.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		} else {
			echo WPCPM_UI::intro( __( 'The program\'s Doc is the master for what the agreement says. The site generates agreements from its own copy, and the version is the day the Doc was last changed when that copy was taken.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		foreach ( $tables as $pairs ) {
			self::render_pairs( $pairs, __( 'The template', 'wpcredits-program-manager' ) );
		}

		self::render_versions();
		echo '</div></details></section>';
	}

	/**
	 * How many agreements in force were signed against each version, newest first, each count a link to those schools.
	 */
	private static function render_versions(): void {
		$by = array();

		foreach ( self::picked( self::FORCE, '', array() ) as $row ) {
			$by[ (string) $row['summary']['template_version'] ][] = $row['one'];
		}

		if ( array() === $by ) {
			return;
		}

		// A version is a date, so the newest comes first and the agreements with none come last.
		krsort( $by, SORT_STRING );

		$pairs = array();

		foreach ( $by as $version => $schools ) {
			$version = (string) $version;
			$href    = self::address( self::FORCE, '', array( 'version' => '' !== $version ? $version : self::NONE ) );
			$pairs[] = array(
				'' !== $version ? $version : __( 'No version recorded (their own text, or an older agreement)', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $href ) . '">' . esc_html( WPCPM_Institution_Talks_View::count_words( $schools ) ) . '</a>',
			);
		}

		echo WPCPM_UI::heading( __( 'Agreements in force, by the version signed', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		self::render_pairs( $pairs, __( 'Agreements in force, by the version signed', 'wpcredits-program-manager' ) );
	}
}
