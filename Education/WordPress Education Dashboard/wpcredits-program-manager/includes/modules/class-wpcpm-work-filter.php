<?php
/**
 * Whose work the Administrator Dashboard's Overview shows, and the page Students gone quiet: one Administrator and one
 * country, chosen once for every card about schools and students.
 *
 * Whose a school is, is Partnerships' own rule (`WPCPM_Institution_Talks_View::looked_after_by()`): assigned to the
 * person, or assigned to nobody in a country they look after. So a person chosen here holds the schools that
 * Partnerships and the Students list hold for them.
 *
 * Students gone quiet adds a third choice of its own, one institution (`with_school()`).
 *
 * It narrows what is drawn. The number beside the view in the menu, and the cards about sponsors, hold everything.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The choice of whose work is shown, read from the address.
 */
final class WPCPM_Work_Filter {

	/** The address argument of the Administrator: an account ID, or `none`. */
	const ARG_ADMIN = 'wpcpm_work_admin';

	/** The address argument of the country: its name, as Partnerships takes it, or `none`. */
	const ARG_COUNTRY = 'wpcpm_work_country';

	/**
	 * The address argument of the institution: its record ID. Only Students gone quiet has this choice, so it is named as
	 * one of that list's own arguments, and the press of a row brings it back with them (`WPCPM_Return`).
	 */
	const ARG_SCHOOL = 'wpcpm_quiet_school';

	/** The Overview's queues that are about a school or its students, by their keys: the ones a choice can hold. */
	const QUEUES = array( 'applications', 'agreements', 'reports', 'requests', 'registrations', 'enrollments', 'graduation', 'student-interests' );

	/** Nobody assigned; no country on record. */
	const NONE = 'none';

	/**
	 * The countries there are to choose, read once a request.
	 *
	 * @var array<string, string>|null
	 */
	private static $countries = null;

	/**
	 * Whether there is a choice to make, as Partnerships.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return WPCPM_Institution_Talks_View::shown();
	}

	/**
	 * What the address asks for. A value that is no Administrator's account, or no country a school is in, is no choice.
	 *
	 * @param array|null $request The address's arguments; null reads the request's own.
	 * @return array{admin: string, country: string} Each '' for no choice.
	 */
	public static function asked( ?array $request = null ): array {
		if ( null === $request ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- What to show, read to draw the page; each value is checked below and nothing is changed by it.
			$request = $_GET;
		}

		$admin   = self::word( $request, self::ARG_ADMIN );
		$country = self::word( $request, self::ARG_COUNTRY );
		$holder  = ctype_digit( $admin ) && (int) $admin > 0 && user_can( (int) $admin, WPCPM_Roles::CAP_MANAGE );

		return array(
			'admin'   => self::NONE === $admin || $holder ? $admin : '',
			'country' => '' === $country || self::NONE === $country || in_array( $country, self::countries(), true ) ? $country : '',
		);
	}

	/**
	 * The choice with an institution beside the other two, for the page that offers it. A value that is no school of
	 * Partnerships is no choice.
	 *
	 * @param array      $asked   `asked()`.
	 * @param array|null $request The address's arguments; null reads the request's own.
	 * @return array{admin: string, country: string, school: string} Each '' for no choice.
	 */
	public static function with_school( array $asked, ?array $request = null ): array {
		if ( null === $request ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- What to show, read to draw the page; the value is checked below and nothing is changed by it.
			$request = $_GET;
		}

		$school          = self::word( $request, self::ARG_SCHOOL );
		$asked['school'] = '' !== $school && isset( WPCPM_Institution_Talks_View::facts()[ $school ] ) ? $school : '';

		return $asked;
	}

	/**
	 * Whether anything is chosen.
	 *
	 * @param array $asked `asked()`, or `with_school()`.
	 * @return bool
	 */
	public static function chosen( array $asked ): bool {
		return '' !== $asked['admin'] . $asked['country'] . ( $asked['school'] ?? '' );
	}

	/**
	 * Whether the choice holds a school. One the site has no record of is assigned to nobody and in no country.
	 *
	 * @param array  $asked       `asked()`, or `with_school()`.
	 * @param string $institution The school's record ID; '' for a row with none.
	 * @return bool
	 */
	public static function holds( array $asked, string $institution ): bool {
		if ( ! self::chosen( $asked ) ) {
			return true;
		}

		if ( '' !== ( $asked['school'] ?? '' ) && $asked['school'] !== $institution ) {
			return false;
		}

		$facts = WPCPM_Institution_Talks_View::facts()[ $institution ] ?? array();

		return self::holds_one( $asked, (int) ( $facts['assigned'] ?? 0 ), (string) ( $facts['country'] ?? '' ), (string) ( $facts['country_name'] ?? '' ) );
	}

	/**
	 * Whether the choice holds one assignment and one country: a school's, or an application's own.
	 *
	 * @param array  $asked    `asked()`.
	 * @param int    $assigned The account it is assigned to; 0 for nobody.
	 * @param string $country  The country's code.
	 * @param string $name     The country's name.
	 * @return bool
	 */
	public static function holds_one( array $asked, int $assigned, string $country, string $name ): bool {
		$facts = array(
			'assigned' => $assigned,
			'country'  => trim( $country ),
		);

		if ( self::NONE === $asked['admin'] && WPCPM_Institution_Talks_View::assignee_of( $facts ) > 0 ) {
			return false;
		}

		if ( '' !== $asked['admin'] && self::NONE !== $asked['admin'] && ! WPCPM_Institution_Talks_View::looked_after_by( $facts, (int) $asked['admin'] ) ) {
			return false;
		}

		$name = self::land( $country, $name );

		return '' === $asked['country'] || ( self::NONE === $asked['country'] ? '' === $name : $name === $asked['country'] );
	}

	/**
	 * A country's name as the site calls it now. A school and an application keep the name of the day they came, so a
	 * renamed country would be two choices, each holding half of its rows.
	 *
	 * @param string $country The country's record ID, or ''.
	 * @param string $name    The name kept beside it.
	 * @return string
	 */
	private static function land( string $country, string $name ): string {
		$now = '' !== trim( $country ) ? trim( (string) WPCPM_Countries::name_of( trim( $country ) ) ) : '';

		return '' !== $now ? $now : trim( $name );
	}

	/**
	 * The address arguments that ask for the same again: only the choices made.
	 *
	 * @param array $asked `asked()`, or `with_school()`.
	 * @return array<string, string>
	 */
	public static function args( array $asked ): array {
		return array_filter(
			array(
				self::ARG_ADMIN   => (string) $asked['admin'],
				self::ARG_COUNTRY => (string) $asked['country'],
				self::ARG_SCHOOL  => (string) ( $asked['school'] ?? '' ),
			),
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}

	/**
	 * The two fields, a third where the page gives institutions to choose from, and Show, side by side, then what is
	 * chosen, each with the way to take it off.
	 *
	 * @param array         $asked   `asked()`, or `with_school()` with the third field.
	 * @param string        $address The page's address with nothing chosen; not escaped.
	 * @param array         $keep    What else the address holds, as the view's own argument, name => value.
	 * @param string        $anchor  The element to land on after Show, as `#wpcpm-quiet-students`, or ''.
	 * @param string[]|null $schools The institutions to choose from, by record ID, in their order; null for no third field.
	 * @return string Escaped markup.
	 */
	public static function fields( array $asked, string $address, array $keep = array(), string $anchor = '', ?array $schools = null ): string {
		$you    = (int) get_current_user_id();
		$all    = __( 'All', 'wpcredits-program-manager' );
		$admins = array(
			''   => $all,
			$you => __( 'You', 'wpcredits-program-manager' ),
		);

		foreach ( WPCPM_Institution_Assignment::choices() as $account => $name ) {
			if ( (int) $account !== $you ) {
				$admins[ (int) $account ] = (string) $name;
			}
		}

		$admins[ self::NONE ] = __( 'Not assigned', 'wpcredits-program-manager' );

		$countries = self::countries();
		usort(
			$countries,
			static function ( string $a, string $b ): int {
				return strcasecmp( remove_accents( $a ), remove_accents( $b ) );
			}
		);

		$fields = array(
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-work-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $admins,
				'value'   => $asked['admin'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-work-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => $all ) + array_combine( $countries, $countries ) + array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) ),
				'value'   => $asked['country'],
			),
		);

		if ( null !== $schools ) {
			$fields[] = array(
				'key'     => 'school',
				'id'      => 'wpcpm-work-school',
				'name'    => self::ARG_SCHOOL,
				'label'   => __( 'Institution', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => $all ) + $schools,
				'value'   => (string) ( $asked['school'] ?? '' ),
			);
		}

		$without = static function ( string $key ) use ( $asked, $address, $anchor ): string {
			return WPCPM_List_State::address( $address, self::args( array_merge( $asked, array( $key => '' ) ) ) ) . $anchor;
		};

		return '<div class="wpcpm-work"><form method="get" action="' . esc_url( $address . $anchor ) . '">' . WPCPM_UI::hidden_fields( $address, $keep ) . WPCPM_UI::narrow( $fields ) . '</form>'
			. WPCPM_UI::chosen( $fields, $without, $address . $anchor ) . '</div>';
	}

	/**
	 * What the Overview and Students gone quiet draw, with only the rows the choice holds: the queues about schools and
	 * students, their totals and how many are late. What is about sponsors, mentors and the site itself stays as it was.
	 *
	 * @param array $data  What `WPCPM_Administrators_Cards::collect()` returned.
	 * @param array $asked `asked()`.
	 * @return array The same keys.
	 */
	public static function narrow( array $data, array $asked ): array {
		if ( ! self::chosen( $asked ) ) {
			return $data;
		}

		$by = static function ( array $rows, string $key ) use ( $asked ): array {
			return array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $asked, $key ): bool {
						return is_array( $row ) && self::holds( $asked, trim( (string) ( $row[ $key ] ?? '' ) ) );
					}
				)
			);
		};

		if ( isset( $data['applications'] ) ) {
			// Each by its own Administrator and country: an application is of no school yet.
			$data['applications'] = WPCPM_Application_Lists::read(
				static function ( $id ) use ( $asked ): bool {
					return self::holds_one(
						$asked,
						(int) get_post_meta( $id, WPCPM_Institution_Application::META_ASSIGNED, true ),
						(string) get_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY, true ),
						(string) get_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY_NAME, true )
					);
				}
			);
		}

		// A queue the page reads only the oldest of is read whole, so what waits past them is found for the choice.
		if ( isset( $data['agreements'] ) && count( (array) ( $data['agreements']['awaiting'] ?? array() ) ) >= WPCPM_Administrators_Cards::QUEUE ) {
			$data['agreements']['awaiting'] = WPCPM_Administrators_Cards::awaiting_rows( self::oldest( $asked, WPCPM_Institution_Agreement::awaiting_review( PHP_INT_MAX ), WPCPM_Institution_Agreement::META_INSTITUTION ) );
		}

		if ( isset( $data['requests'] ) && count( (array) ( $data['requests']['open'] ?? array() ) ) >= WPCPM_Administrators_Cards::QUEUE ) {
			$data['requests']['open'] = WPCPM_Administrators_Cards::open_request_rows( self::oldest( $asked, WPCPM_Institution_Request::open_ids(), WPCPM_Institution_Request::META_INSTITUTION ) );
		}

		foreach ( array(
			'agreements' => array( 'record', array( 'awaiting', 'returned', 'revoked' ), 'awaiting' ),
			'reports'    => array( 'institution', array( 'queue', 'due', 'approved' ), '' ),
			'requests'   => array( 'institution', array( 'open', 'closed' ), 'open' ),
		) as $queue => $of ) {
			if ( ! isset( $data[ $queue ] ) ) {
				continue;
			}

			foreach ( $of[1] as $list ) {
				$data[ $queue ][ $list ] = $by( (array) ( $data[ $queue ][ $list ] ?? array() ), $of[0] );
			}

			if ( '' !== $of[2] ) {
				$data[ $queue ]['overdue'] = self::late( $data[ $queue ][ $of[2] ], $of[0] );
			}
		}

		foreach ( array( 'graduation', 'registrations' ) as $queue ) {
			if ( isset( $data[ $queue ] ) ) {
				$data[ $queue ] = $by( (array) $data[ $queue ], 'institution' );
			}
		}

		if ( ! empty( $data['student_interests'] ) ) {
			$data['student_interests'] = WPCPM_Student_Interests_Card::read(
				static function ( $id ) use ( $asked ): bool {
					return WPCPM_Student_Interests_Card::held_by( $asked, (int) $id );
				}
			);
		}

		// Only the rows the card draws are marked, so the rows it draws now are marked again.
		if ( isset( $data['enrollment_queue'] ) ) {
			$data['enrollment_queue'] = WPCPM_Administrators_Cards::mark_enrollments( $by( (array) $data['enrollment_queue'], 'institution' ) );
		}

		if ( isset( $data['quiet_students']['rows'] ) ) {
			$data['quiet_students']['rows'] = self::quiet( $asked, (array) $data['quiet_students']['rows'] );
		}

		return $data;
	}

	/**
	 * The oldest the choice holds, as many as the page draws, of a queue's posts.
	 *
	 * @param array  $asked `asked()`.
	 * @param int[]  $ids   Every post of the queue, oldest first.
	 * @param string $key   The meta that names a post's school.
	 * @return int[]
	 */
	private static function oldest( array $asked, array $ids, string $key ): array {
		update_meta_cache( 'post', $ids );

		$held = array_filter(
			$ids,
			static function ( $id ) use ( $asked, $key ): bool {
				return self::holds( $asked, trim( (string) get_post_meta( (int) $id, $key, true ) ) );
			}
		);

		return array_slice( array_values( $held ), 0, WPCPM_Administrators_Cards::QUEUE );
	}

	/**
	 * How many of a queue's rows are late, a test school's left out, as the cards count them.
	 *
	 * @param array[] $rows The rows.
	 * @param string  $key  Where a row names its school.
	 * @return int
	 */
	private static function late( array $rows, string $key ): int {
		$tests = WPCPM_Test_Institutions::test_ids();
		$late  = 0;

		foreach ( $rows as $row ) {
			if ( ! empty( $row['overdue'] ) && ! in_array( trim( (string) $row[ $key ] ), $tests, true ) ) {
				++$late;
			}
		}

		return $late;
	}

	/**
	 * The quiet students whose school the choice holds. Their list names no school, so it is read from their accounts.
	 *
	 * @param array   $asked `asked()`.
	 * @param array[] $rows  The list's rows.
	 * @return array[]
	 */
	private static function quiet( array $asked, array $rows ): array {
		update_meta_cache( 'user', array_map( 'intval', array_column( $rows, 'user_id' ) ) );

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $asked ): bool {
					return self::holds( $asked, WPCPM_Student_Flags::school_of( (int) ( $row['user_id'] ?? 0 ) ) );
				}
			)
		);
	}

	/**
	 * The names of the countries the schools are in, and those of the applications waiting: a school that applies is in
	 * Partnerships only once somebody has decided.
	 *
	 * @return string[]
	 */
	private static function countries(): array {
		if ( null === self::$countries ) {
			self::$countries = array();
			$ids             = WPCPM_Institution_Application::application_ids( WPCPM_Institutions::open_states() );
			$kept            = array_values( WPCPM_Institution_Talks_View::facts() );

			update_meta_cache( 'post', $ids );

			foreach ( $ids as $id ) {
				$kept[] = array(
					'country'      => get_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY, true ),
					'country_name' => get_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY_NAME, true ),
				);
			}

			foreach ( $kept as $one ) {
				$name = self::land( (string) ( $one['country'] ?? '' ), (string) ( $one['country_name'] ?? '' ) );

				if ( '' !== $name ) {
					self::$countries[ $name ] = $name;
				}
			}
		}

		return array_values( self::$countries );
	}

	/**
	 * One argument's words, cleaned; '' for a value that is no word.
	 *
	 * @param array  $request The address's arguments.
	 * @param string $name    The argument.
	 * @return string
	 */
	private static function word( array $request, string $name ): string {
		return isset( $request[ $name ] ) && is_string( $request[ $name ] ) ? sanitize_text_field( wp_unslash( $request[ $name ] ) ) : '';
	}
}
