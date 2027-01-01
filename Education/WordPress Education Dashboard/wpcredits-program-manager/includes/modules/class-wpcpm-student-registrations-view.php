<?php
/**
 * Administrator Dashboard - the Registrations view (1.123.140).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators look for a form a student sent, at `?wpcpm_view=student-registrations`: what the wp-admin
 * Students screen's Registrations tab held.
 *
 * Its one question is "a student says they registered and I cannot find them", so All holds every form but the ones
 * taken for spam, the ones not confirmed too, a search says how many more it finds in the set not shown, and a row leads
 * to the student the form became. Most forms need nobody: the site makes them into enrollments. The ones that need an
 * Administrator are the ones that could not be added and the ones held past the form's 200 a day, and those are also a
 * card on Overview.
 *
 * The registrations, their states and the three presses are `WPCPM_Student_Registration`'s and
 * `WPCPM_Student_Registrations_Tab`'s: this class draws them. A press goes back to where it was made, the list as it
 * stood or the form's own page, and the view prints its outcome.
 */
final class WPCPM_Student_Registrations_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'student-registrations';

	/** The list's address arguments start with it. */
	const PREFIX = 'wpcpm_registrations';

	/** The set shown, one of SHOW. */
	const ARG_SHOW = 'wpcpm_registrations_show';

	/** Words to find in the name or the address. */
	const ARG_FIND = 'wpcpm_registrations_find';

	/** The first day a form was sent on, as `Y-m-d`. */
	const ARG_FROM = 'wpcpm_registrations_from';

	/** The one registration shown, by its ID. */
	const ARG_ONE = 'wpcpm_registrations_one';

	/** Every form but the ones taken for spam. */
	const ALL = 'all';

	/** The ones an Administrator has to act on: could not be made into an enrollment, or held past 200 a day. */
	const NEEDS = 'needs';

	/** Not an enrollment yet: the site tries again every hour. */
	const WAITING = 'waiting';

	/** Sent, its address not confirmed by the link the student was sent. */
	const UNCONFIRMED = 'unconfirmed';

	/** Taken for spam. */
	const SPAM = 'spam';

	/** The sets, in the filter's order; the first is the one the view opens with. */
	const SHOW = array( self::ALL, self::NEEDS, self::WAITING, self::UNCONFIRMED, self::SPAM );

	/** The card's key on Overview, and with `wpcpm-` its anchor. */
	const CARD = 'registrations';

	/** How many registrations the card draws; the list holds them all. */
	const CARD_MAX = 10;

	/**
	 * Every registration, the last one sent first, read once for the request.
	 *
	 * @var array[]|null
	 */
	private static $rows = null;

	/**
	 * Forget what was read, so the next drawing reads the site again.
	 */
	public static function forget(): void {
		self::$rows = null;
	}

	/**
	 * Whether the view is the page's: only once the site keeps the students' record. Until then the forms are read on the
	 * wp-admin Students screen, in the words of the record they are written to.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The page of one registration.
	 *
	 * @param int $id The registration.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function one_url( int $id ): string {
		$page = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		return '' === $page ? '' : (string) add_query_arg( self::ARG_ONE, $id, $page );
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);
		$asked = self::asked( self::ARG_ONE );
		$one   = '' === $asked ? null : self::row_of( $asked );

		if ( null !== $one ) {
			self::render_one( $one, $frame );

			return;
		}

		self::render_all( $frame, '' !== $asked );
	}

	/**
	 * The list.
	 *
	 * @param array $frame `render()`'s.
	 * @param bool  $gone  Whether the address asks for a registration the site does not hold.
	 */
	private static function render_all( array $frame, bool $gone ): void {
		$show   = self::show();
		$find   = self::asked( self::ARG_FIND );
		$from   = self::from();
		$state  = self::list_state( get_current_user_id() );
		$rows   = self::ordered( self::picked( $show, $find, $from ), $state );
		$page   = WPCPM_List_State::slice( $rows, $state );
		$link   = static function ( array $list_args ) use ( $show, $find, $from ): string {
			return self::address( $show, $find, $from, $list_args );
		};
		$first  = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$fields = array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-registrations-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find by name or email address', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
			array(
				'key'   => 'from',
				'id'    => 'wpcpm-registrations-from',
				'name'  => self::ARG_FROM,
				'label' => __( 'Sent on or after', 'wpcredits-program-manager' ),
				'type'  => 'date',
				'value' => $from,
				'words' => WPCPM_Dates::day( $from ),
			),
		);

		self::render_head( (string) $frame['page_name'], esc_html__( 'Registrations', 'wpcredits-program-manager' ), esc_html( self::needs_words() ) . ' ' . WPCPM_Settings_View::link( 'public-forms', __( 'Open or close the registration form', 'wpcredits-program-manager' ) ) );
		self::render_said( $frame, $gone );
		self::render_bar( $show, $find, $from, $fields, $state );
		$without = static function ( string $key ) use ( $show, $find, $from, $first ): string {
			return 'find' === $key ? self::address( $show, '', $from, $first ) : self::address( $show, $find, '', $first );
		};

		echo WPCPM_UI::chosen( $fields, $without, self::address( $show, '', '', $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() === $rows ) {
			echo WPCPM_UI::none_found( '' === $find . $from ? self::nothing( $show ) : __( 'No registration matches.', 'wpcredits-program-manager' ), $fields, self::tabs()[ $show ], self::wider( $show, $find, $from ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		self::render_elsewhere( $show, $find, $from );

		echo WPCPM_UI::list_head( self::count_words( $rows ), '', self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().
		self::render_list( $page['rows'], $state, $page, $link );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every registration, the last one sent first.
	 *
	 * @return array[] Each as `row()` makes it.
	 */
	private static function read(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}

		self::$rows = array();
		$tests      = WPCPM_Test_Institutions::test_ids();

		foreach ( WPCPM_Student_Registration::in_states( WPCPM_Student_Registration::states() ) as $post ) {
			self::$rows[ (int) $post->ID ] = self::row( $post, $tests );
		}

		return self::$rows;
	}

	/**
	 * One registration, as the list and its page read it.
	 *
	 * A second form from an address keeps no answers of its own when it was filed under the first: the first one's name,
	 * address and institution are then its own.
	 *
	 * @param WP_Post  $post  The registration.
	 * @param string[] $tests The record IDs of the test institutions.
	 * @return array `id`, `post`, `state`, `set` (the set it is in beside All), `name`, `email`, `institution` (the record
	 *               ID or name it holds), `school` (its name), `at` (when it was sent, Unix), `held` and `test`.
	 */
	private static function row( WP_Post $post, array $tests ): array {
		$state  = WPCPM_Student_Registration::state_of( $post );
		$first  = WPCPM_Student_Registrations_Tab::first_of( $post );
		$from   = null !== $first && array() === WPCPM_Student_Registration::fields_of( $post ) ? $first : $post;
		$fields = WPCPM_Student_Registration::fields_of( $from );
		$school = self::text( $fields['institution'] ?? '' );
		$held   = WPCPM_Student_Registration::STATE_WAITING === $state && WPCPM_Student_Registrations_Tab::is_held( $post );
		$sets   = array(
			WPCPM_Student_Registration::STATE_WAITING     => self::WAITING,
			WPCPM_Student_Registration::STATE_UNCONFIRMED => self::UNCONFIRMED,
			WPCPM_Student_Registration::STATE_PUBLISHING  => self::UNCONFIRMED,
			WPCPM_Student_Registration::STATE_FAILED      => self::NEEDS,
			WPCPM_Student_Registration::STATE_SPAM        => self::SPAM,
		);

		return array(
			'id'          => (int) $post->ID,
			'post'        => $post,
			'state'       => $state,
			'set'         => $held ? self::NEEDS : ( $sets[ $state ] ?? self::ALL ),
			'name'        => WPCPM_Student_Registration::name_of( $from ),
			'email'       => self::text( $fields['email'] ?? '' ),
			'institution' => $school,
			'school'      => self::text( WPCPM_Student_Airtable_Row::institution_links()[ $school ] ?? $school ),
			'at'          => (int) WPCPM_Student_Registration::sent_at( $post ),
			'held'        => $held,
			'test'        => WPCPM_Student_Registration::is_test_registration( $from, $tests ),
		);
	}

	/**
	 * The registration an address names.
	 *
	 * @param string $id Its ID as typed.
	 * @return array|null A row of `read()`; null for one the site does not hold.
	 */
	private static function row_of( string $id ): ?array {
		return 1 === preg_match( '/^[1-9][0-9]{0,18}\z/', $id ) ? ( self::read()[ (int) $id ] ?? null ) : null;
	}

	/**
	 * The registrations that need an Administrator, the oldest first: the ones that could not be added and the ones held.
	 * Overview asks for these alone, so the others are not read for it.
	 *
	 * @return array[] Each as `row()` makes it.
	 */
	public static function needing(): array {
		if ( ! self::shown() ) {
			return array();
		}

		$rows = self::$rows;

		if ( null === $rows ) {
			$tests = WPCPM_Test_Institutions::test_ids();
			$rows  = array();

			foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_FAILED, WPCPM_Student_Registration::STATE_WAITING ) ) as $post ) {
				$rows[] = self::row( $post, $tests );
			}
		}

		$rows = array_filter(
			$rows,
			static function ( array $row ): bool {
				return self::NEEDS === $row['set'];
			}
		);

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return array( $a['at'], $a['id'] ) <=> array( $b['at'], $b['id'] );
			}
		);

		return $rows;
	}

	/**
	 * The student a registration became, or the one its address already belonged to: by the enrollment it made, by the
	 * account it was settled on, else by its address, a current enrollment before a closed one.
	 *
	 * @param array $row A row of `read()`.
	 * @return array|null A row of the list of students; null for none on the site's record.
	 */
	private static function student_of( array $row ): ?array {
		if ( ! in_array( $row['state'], array( WPCPM_Student_Registration::STATE_WRITTEN, WPCPM_Student_Registration::STATE_ACCOUNT, WPCPM_Student_Registration::STATE_ALREADY ), true ) ) {
			return null;
		}

		$first   = WPCPM_Student_Registrations_Tab::first_of( $row['post'] );
		$outcome = WPCPM_Student_Registration::outcome_of( null !== $first ? $first : $row['post'] );
		$keys    = array_filter( array( self::text( $outcome['enrollment'] ?? '' ), self::text( $outcome['record'] ) ) );
		$user    = (int) $outcome['user'];
		$found   = null;
		$sure    = 0;

		foreach ( (array) ( WPCPM_People_Views::list_view()['enrollments'] ?? array() ) as $one ) {
			if ( ! is_array( $one ) || '' === self::text( $one['key'] ?? '' ) ) {
				continue;
			}

			if ( in_array( self::text( $one['key'] ), $keys, true ) ) {
				return $one;
			}

			// The account the form was filed under comes before the address, which another student may use by now.
			$same = $user > 0 && (int) ( $one['user_id'] ?? 0 ) === $user ? 2 : (int) ( '' !== $row['email'] && 0 === strcasecmp( self::text( $one['email'] ?? '' ), $row['email'] ) );

			if ( $same > $sure || ( $same > 0 && $same === $sure && WPCPM_Enrollment_States::is_current( self::text( $one['state'] ?? '' ) ) ) ) {
				$found = $one;
				$sure  = $same;
			}
		}

		// What a form made is its own student or none: another of the same address is no answer to what became of it.
		return WPCPM_Student_Registration::STATE_WRITTEN === $row['state'] ? null : $found;
	}

	/**
	 * A value as text, trimmed; '' for anything that is no text.
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A text as it is compared: no accents, no capitals.
	 *
	 * @param string $text The text.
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
	 * The set shown.
	 *
	 * @return string
	 */
	private static function show(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : self::ALL;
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
	 * The first day asked for.
	 *
	 * @return string `Y-m-d`; '' for none, or for a value that is no day.
	 */
	private static function from(): string {
		$asked = self::asked( self::ARG_FROM );

		return 10 === strlen( $asked ) && '' !== WPCPM_Dates::day( $asked ) ? $asked : '';
	}

	/**
	 * What the list sorts by, each with its heading and what it holds.
	 *
	 * @return array[] A sort's key => the column's name, then 'text' or 'date'.
	 */
	private static function sorts(): array {
		return array(
			'sent'        => array( __( 'Sent', 'wpcredits-program-manager' ), 'date' ),
			'student'     => array( __( 'Student', 'wpcredits-program-manager' ), 'text' ),
			'institution' => array( __( 'Institution', 'wpcredits-program-manager' ), 'text' ),
		);
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address: the last one sent first.
	 *
	 * @param int $user_id The reader whose rows a page are read and kept.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts() ), 'sent', 'desc', null, $user_id );
	}

	/**
	 * The address of the list with a reader's choices: the set (left out when it is the first), the search, the first
	 * day, then the sort, the page and the rows.
	 *
	 * @param string $show      The set shown.
	 * @param string $find      Words to find.
	 * @param string $from      `from()`.
	 * @param array  $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, string $from, array $list_args = array() ): string {
		return WPCPM_List_State::address(
			(string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
			array(
				self::ARG_SHOW => self::ALL === $show ? '' : $show,
				self::ARG_FIND => $find,
				self::ARG_FROM => $from,
			) + $list_args
		);
	}

	/**
	 * A set's registrations that match the search and were sent on a day or after it, on the site's clock, as the list
	 * shows the day.
	 *
	 * @param string $show The set.
	 * @param string $find Words to find in the name or the address, '' for every one.
	 * @param string $from `from()`, '' for any day.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find, string $from = '' ): array {
		$words = self::fold( $find );

		return array_values(
			array_filter(
				self::read(),
				static function ( array $row ) use ( $show, $words, $from ): bool {
					$in = self::ALL === $show ? self::SPAM !== $row['set'] : $show === $row['set'];

					if ( '' !== $from && ( $row['at'] < 1 || wp_date( 'Y-m-d', $row['at'] ) < $from ) ) {
						return false;
					}

					return $in && ( '' === $words || false !== strpos( self::fold( $row['name'] . ' ' . $row['email'] ), $words ) );
				}
			)
		);
	}

	/**
	 * The rows in the order asked; rows the sort holds equal stay with the last one sent first.
	 *
	 * @param array[] $picked `picked()`.
	 * @param array   $state  `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $picked, array $state ): array {
		return WPCPM_List_State::order(
			$picked,
			$state,
			array(
				'sent'        => static function ( array $row ) {
					return $row['at'];
				},
				'student'     => static function ( array $row ) {
					return '' === $row['name'] ? null : self::fold( $row['name'] );
				},
				'institution' => static function ( array $row ) {
					return '' === $row['school'] ? null : self::fold( $row['school'] );
				},
			)
		);
	}

	/*
	 * Words
	 * --------------------------------------------------------------------
	 */

	/**
	 * How many of some registrations are of a school that is no test.
	 *
	 * @param array[] $rows Rows of `read()`.
	 * @return int
	 */
	private static function real( array $rows ): int {
		return count( $rows ) - count( array_filter( array_column( $rows, 'test' ) ) );
	}

	/**
	 * How many registrations need an Administrator, for the head.
	 *
	 * @return string
	 */
	private static function needs_words(): string {
		$need = self::real( self::needing() );

		return 0 === $need
			? __( 'No registration needs you.', 'wpcredits-program-manager' )
			/* translators: %s: how many registrations an Administrator has to act on. */
			: sprintf( _n( '%s registration needs you.', '%s registrations need you.', $need, 'wpcredits-program-manager' ), number_format_i18n( $need ) );
	}

	/**
	 * How many rows a list holds, in words: a test school's are said apart, since no figure of the program holds them.
	 *
	 * @param array[] $rows Its rows.
	 * @return string As "7 registrations and 1 of a test school".
	 */
	private static function count_words( array $rows ): string {
		$real  = self::real( $rows );
		$tests = count( $rows ) - $real;
		/* translators: %s: how many registrations. */
		$words = sprintf( _n( '%s registration', '%s registrations', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );

		if ( $tests < 1 ) {
			return $words;
		}

		/* translators: 1: how many, as "3 drafts", 2: how many more are a test school's, which no figure of the program counts. */
		return sprintf( _n( '%1$s and %2$s of a test school', '%1$s and %2$s of test schools', $tests, 'wpcredits-program-manager' ), $words, number_format_i18n( $tests ) );
	}

	/**
	 * What a set is for, in one line beside its count: what to do with it, or why there is nothing to do.
	 *
	 * @param string $show The set.
	 * @return string '' for all of them.
	 */
	private static function purpose( string $show ): string {
		switch ( $show ) {
			case self::NEEDS:
				return __( 'Try again adds the student at once and emails them, or says why it could not. To add one held for you, or to mark one as spam, open it first.', 'wpcredits-program-manager' );
			case self::WAITING:
				return __( 'The site tries these again every hour. There is nothing for you to do.', 'wpcredits-program-manager' );
			case self::UNCONFIRMED:
				return __( 'Each counts once the student opens the link in their email. If that email has not gone yet, the site keeps trying.', 'wpcredits-program-manager' );
			case self::SPAM:
				return __( 'Put back sends the student a link, unless one they hold still works or they have registered again since. The registration counts once they open it. Delete for good emails nobody.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * What an empty set says when nothing was looked for.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function nothing( string $show ): string {
		switch ( $show ) {
			case self::NEEDS:
				return __( 'No registration needs you.', 'wpcredits-program-manager' );
			case self::WAITING:
				return __( 'No registration is waiting.', 'wpcredits-program-manager' );
			case self::UNCONFIRMED:
				return __( 'Every student has confirmed their address.', 'wpcredits-program-manager' );
			case self::SPAM:
				return __( 'No registration was taken for spam.', 'wpcredits-program-manager' );
		}

		return __( 'Nobody has registered through the form on the site yet.', 'wpcredits-program-manager' );
	}

	/**
	 * Where a registration got to: a tag, then a sentence that says why or what happens next.
	 *
	 * @param array      $row     A row of `read()`.
	 * @param array|null $student `student_of()`.
	 * @return string[] The tag's words, its tone, then the sentence, '' for none.
	 */
	private static function got_to( array $row, ?array $student ): array {
		$post  = $row['post'];
		$error = self::text( WPCPM_Student_Registration::outcome_of( $post )['error'] );
		/* translators: %s: where the student is in the program now, as "Enrolled". */
		$now = null === $student ? '' : sprintf( __( 'Now: %s', 'wpcredits-program-manager' ), WPCPM_Enrollment_States::words( self::text( $student['state'] ?? '' ) ) );

		if ( $row['held'] ) {
			return array( __( 'Held for you', 'wpcredits-program-manager' ), 'red', __( 'More than 200 registrations arrived that day, so this one waits for you.', 'wpcredits-program-manager' ) );
		}

		switch ( $row['state'] ) {
			case WPCPM_Student_Registration::STATE_WRITTEN:
				return array( __( 'Added', 'wpcredits-program-manager' ), 'green', '' !== $now ? $now : __( 'The student is no longer on the site\'s record.', 'wpcredits-program-manager' ) );

			case WPCPM_Student_Registration::STATE_ACCOUNT:
				return array( __( 'Has an account already', 'wpcredits-program-manager' ), '', '' !== $now ? $now : __( 'That account is no student\'s now.', 'wpcredits-program-manager' ) );

			case WPCPM_Student_Registration::STATE_ALREADY:
				return array( __( 'Registered already', 'wpcredits-program-manager' ), '', '' !== $now ? $now : __( 'The address sent an earlier registration.', 'wpcredits-program-manager' ) );

			case WPCPM_Student_Registration::STATE_WAITING:
				return array( __( 'Waiting', 'wpcredits-program-manager' ), 'amber', '' !== $error ? WPCPM_Student_Registrations_Tab::error_text( $error, true, true ) : __( 'The student could not be added yet. The site tries again every hour.', 'wpcredits-program-manager' ) );

			case WPCPM_Student_Registration::STATE_FAILED:
				return array( __( 'Could not be added', 'wpcredits-program-manager' ), 'red', '' !== $error ? WPCPM_Student_Registrations_Tab::error_text( $error, true ) : '' );

			case WPCPM_Student_Registration::STATE_UNCONFIRMED:
				$fate = WPCPM_Student_Registration::link_fate( $post );

				if ( 'later' === $fate['fate'] ) {
					/* translators: %s: the last day the email can still be sent. */
					return array( __( 'Email not sent yet', 'wpcredits-program-manager' ), '', sprintf( __( 'The email with the link to confirm is not sent yet. The site tries again every hour until %s. After that day the student has to send the form again.', 'wpcredits-program-manager' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ), $fate['at'] ) ) );
				}

				return array( __( 'Not confirmed', 'wpcredits-program-manager' ), '', WPCPM_Student_Registrations_Tab::unconfirmed_line( $post ) );

			case WPCPM_Student_Registration::STATE_PUBLISHING:
				return array( __( 'Email not sent yet', 'wpcredits-program-manager' ), '', __( 'The student gets an email with a link to confirm. The site sends it within the hour.', 'wpcredits-program-manager' ) );
		}

		return array( __( 'Spam', 'wpcredits-program-manager' ), '', '' );
	}

	/**
	 * What is said when the email that tells the student what became of the form did not go.
	 *
	 * @param array $row A row of `read()`.
	 * @return string '' when it went, or none was due.
	 */
	private static function unsent_words( array $row ): string {
		$signals = WPCPM_Student_Registration::signals_of( $row['post'] );

		if ( in_array( WPCPM_Student_Registration_Process::SIGNAL_MAIL_CEILING, $signals, true ) ) {
			return __( 'The email to the student was not sent: the day\'s limit on emails was reached.', 'wpcredits-program-manager' );
		}

		return in_array( WPCPM_Student_Registration_Process::SIGNAL_MAIL_FAILED, $signals, true ) ? __( 'The email to the student could not be sent.', 'wpcredits-program-manager' ) : '';
	}

	/**
	 * A registration's name, in words when it holds none.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function name( array $row ): string {
		return '' !== $row['name'] ? $row['name'] : __( '(no name)', 'wpcredits-program-manager' );
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 * @param string $title     The view's title, escaped.
	 * @param string $lede      The line under it, escaped.
	 */
	private static function render_head( string $page_name, string $title, string $lede ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		echo '<p class="wpcpm-head__title">' . $title . '</p><p class="wpcpm-head__lede">' . $lede . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the callers.
		echo '</div></header>';
	}

	/**
	 * What the page has to say, then what the last press on a registration did.
	 *
	 * @param array $frame `render()`'s.
	 * @param bool  $gone  Whether the address asks for a registration the site does not hold: said when no press says more.
	 */
	private static function render_said( array $frame, bool $gone = false ): void {
		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		$who  = self::text( WPCPM_Flash::take( WPCPM_Student_Registrations_Tab::FLASH_WHO ) );
		$said = WPCPM_Student_Registrations_Tab::messages( $who )[ sanitize_key( self::text( WPCPM_Flash::take( WPCPM_Student_Registrations_Tab::FLASH ) ) ) ] ?? null;

		if ( null === $said && $gone ) {
			$said = array( 'warning', __( 'That registration is no longer kept.', 'wpcredits-program-manager' ) );
		}

		if ( null !== $said ) {
			echo WPCPM_Dashboard_Card::message( (string) $said[0], (string) $said[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			self::ALL         => __( 'All', 'wpcredits-program-manager' ),
			self::NEEDS       => __( 'Needs you', 'wpcredits-program-manager' ),
			self::WAITING     => __( 'Waiting', 'wpcredits-program-manager' ),
			self::UNCONFIRMED => __( 'Not confirmed', 'wpcredits-program-manager' ),
			self::SPAM        => __( 'Spam', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the search and the first day, in one GET form with one button.
	 *
	 * @param string  $show   The set shown.
	 * @param string  $find   Words to find.
	 * @param string  $from   `from()`.
	 * @param array[] $fields The two fields, as `WPCPM_UI::narrow()` takes them.
	 * @param array   $state  `list_state()`.
	 */
	private static function render_bar( string $show, string $find, string $from, array $fields, array $state ): void {
		$items = array();

		foreach ( self::tabs() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => self::real( self::picked( $key, '' ) ),
				'href'    => self::address( $key, $find, $from, WPCPM_List_State::args( $state, array( 'page' => 1 ) ) ),
				'current' => $show === $key,
			);
		}

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-registrations-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().

		if ( self::ALL !== $show ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		}

		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>' . WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Where a search that finds nothing here finds something: under All, else under Spam, which All leaves out.
	 *
	 * @param string $show The set shown.
	 * @param string $find Words to find.
	 * @param string $from `from()`.
	 * @return array `WPCPM_UI::wider()`; empty when there is nothing wider to name.
	 */
	private static function wider( string $show, string $find, string $from ): array {
		foreach ( array_diff( array( self::ALL, self::SPAM ), array( $show ) ) as $set ) {
			$count = count( self::picked( $set, $find, $from ) );

			if ( $count > 0 ) {
				return WPCPM_UI::wider( $count, self::tabs()[ $set ], self::address( $set, $find, $from ) );
			}
		}

		return self::ALL === $show ? array() : WPCPM_UI::wider( 0, self::tabs()[ self::ALL ], '' );
	}

	/**
	 * How many more a search finds in the sets not shown, each a link to them there: somebody who says they registered is
	 * often under Spam, and a search in one set must not read as a search in all.
	 *
	 * @param string $show The set shown.
	 * @param string $find Words to find.
	 * @param string $from `from()`, which the search keeps to.
	 */
	private static function render_elsewhere( string $show, string $find, string $from ): void {
		if ( '' === $find ) {
			return;
		}

		$here = count( self::picked( $show, $find, $from ) );
		$more = array(
			// All holds the set shown too, unless that is All itself or Spam.
			self::ALL  => self::ALL === $show ? 0 : count( self::picked( self::ALL, $find, $from ) ) - ( self::SPAM === $show ? 0 : $here ),
			self::SPAM => self::SPAM === $show ? 0 : count( self::picked( self::SPAM, $find, $from ) ),
		);

		foreach ( array_filter( $more ) as $set => $count ) {
			$words = self::ALL === $set
				/* translators: %s: how many more registrations match a search. "All" is a set's name on the same page. */
				? _n( '%s more matches under All', '%s more match under All', $count, 'wpcredits-program-manager' )
				/* translators: %s: how many more registrations match a search. "Spam" is a set's name on the same page. */
				: _n( '%s more matches under Spam', '%s more match under Spam', $count, 'wpcredits-program-manager' );

			echo WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( self::address( $set, $find, $from ) ) . '">' . esc_html( sprintf( $words, number_format_i18n( $count ) ) ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
		}
	}

	/**
	 * The table, a registration a row, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, array $state, array $page, callable $address ): void {
		$columns = WPCPM_List_State::columns(
			array(
				'student'     => array(
					'key'    => 'student',
					'label'  => __( 'Student', 'wpcredits-program-manager' ),
					'kind'   => 'text',
					'header' => 'row',
					'sorts'  => 'student',
				),
				'institution' => array(
					'key'   => 'institution',
					'label' => __( 'Institution', 'wpcredits-program-manager' ),
					'kind'  => 'text',
					'sorts' => 'institution',
				),
				'sent'        => array(
					'key'   => 'sent',
					'label' => __( 'Sent', 'wpcredits-program-manager' ),
					'kind'  => 'date',
					'sorts' => 'sent',
				),
				'what'        => array(
					'key'   => 'what',
					'label' => __( 'What happened', 'wpcredits-program-manager' ),
					'kind'  => 'text',
				),
				'action'      => array(
					'key'   => 'action',
					'label' => '',
					'kind'  => 'action',
				),
			),
			$state,
			$address
		);
		$chosen  = self::chosen( $state );
		$none    = esc_html__( 'Not recorded', 'wpcredits-program-manager' );

		echo WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Registrations', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::table_open().

		foreach ( $rows as $row ) {
			$student = self::student_of( $row );
			$sent    = WPCPM_Dates::day( $row['at'] );
			$own     = WPCPM_List_State::address( self::one_url( $row['id'] ), $chosen );
			$cells   = array(
				'student'     => '<a href="' . esc_url( $own ) . '">' . WPCPM_UI::breakable( self::name( $row ) ) . '</a>' . ( '' !== $row['email'] ? WPCPM_UI::cell_sub( '', WPCPM_UI::breakable( $row['email'] ) ) : '' ),
				'institution' => '' !== $row['school'] ? WPCPM_UI::breakable( $row['school'] ) . WPCPM_Test_Institutions::mark( $row['institution'], WPCPM_Test_Institutions::MARK_DASHBOARD ) : null,
				'sent'        => '' !== $sent ? WPCPM_UI::whole( $sent ) : null,
				'what'        => self::what( $row, $student, $chosen ),
				'action'      => self::action( $row, $student, $chosen ),
			);

			echo WPCPM_UI::row_open(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

			foreach ( $columns as $key => $column ) {
				echo null === $cells[ $key ] ? WPCPM_UI::cell( $column, $none, 'empty' ) : WPCPM_UI::cell( $column, $cells[ $key ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell is built escaped above.
			}

			echo WPCPM_UI::row_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		}

		echo WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Registrations, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * What the list is narrowed to, sorted by and its page, as its address holds them: a press and a registration's own
	 * page carry them, so both ways back are to the list as it stood.
	 *
	 * @param array $state `list_state()`.
	 * @return array<string, string|int>
	 */
	private static function chosen( array $state ): array {
		$show = self::show();

		return array(
			self::ARG_SHOW => self::ALL === $show ? '' : $show,
			self::ARG_FIND => self::asked( self::ARG_FIND ),
			self::ARG_FROM => self::from(),
		) + WPCPM_List_State::args( $state );
	}

	/**
	 * What happened, as a cell: the tag, the sentence, and the email that did not go. One filed under an earlier
	 * registration leads to that one, while the site keeps it.
	 *
	 * @param array      $row     A row of `read()`.
	 * @param array|null $student `student_of()`.
	 * @param array      $chosen  `chosen()`, which the earlier registration's page leads back to.
	 * @return string Escaped markup.
	 */
	public static function what( array $row, ?array $student = null, array $chosen = array() ): string {
		list( $words, $tone, $sentence ) = self::got_to( $row, $student );
		$unsent                          = self::unsent_words( $row );
		$first                           = WPCPM_Student_Registrations_Tab::first_of( $row['post'] );
		$line                            = esc_html( $sentence );

		if ( null !== $first ) {
			$link = '<a href="' . esc_url( WPCPM_List_State::address( self::one_url( (int) $first->ID ), $chosen ) ) . '">' . esc_html__( 'Earlier registration', 'wpcredits-program-manager' ) . '</a>';
			$line = null === $student ? $link : sprintf(
				/* translators: 1: where the student is in the program now, as "Now: Enrolled", 2: a link, "Earlier registration". */
				esc_html__( '%1$s. %2$s', 'wpcredits-program-manager' ),
				$line,
				$link
			);
		}

		return WPCPM_UI::tag( $words, $tone ) . ( '' !== $line ? WPCPM_UI::cell_sub( '', $line ) : '' ) . ( '' !== $unsent ? WPCPM_UI::cell_sub( $unsent ) : '' );
	}

	/**
	 * What to do about a row: open the student it became, or its presses.
	 *
	 * @param array      $row     A row of `read()`.
	 * @param array|null $student `student_of()`.
	 * @param array      $chosen  `chosen()`.
	 * @return string Escaped markup; '' for nothing.
	 */
	private static function action( array $row, ?array $student, array $chosen ): string {
		if ( null !== $student ) {
			return self::student_button( $row, $student, 'quiet' );
		}

		$back = static function () use ( $chosen ): void {
			self::way_back( $chosen );
		};
		$out  = $row['held'] ? self::form_button( $row, WPCPM_List_State::address( self::one_url( $row['id'] ), $chosen ), 'quiet' ) : '';

		foreach ( self::presses( $row ) as $press ) {
			$out .= self::press( $row, $press, 'danger' === $press['kind'] ? 'quiet-danger' : 'quiet', $back );
		}

		return $out;
	}

	/**
	 * The way to the answers of a registration, which an Administrator reads before a student held for them is added.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $href The registration's own page.
	 * @param string $kind The button's kind.
	 * @return string Escaped markup.
	 */
	private static function form_button( array $row, string $href, string $kind ): string {
		return WPCPM_UI::button(
			array(
				'label'   => __( 'Read the form', 'wpcredits-program-manager' ),
				'kind'    => $kind,
				'href'    => $href,
				'context' => self::name( $row ),
				'side'    => 'front',
			)
		);
	}

	/**
	 * The way to a student's own page.
	 *
	 * @param array  $row     A row of `read()`.
	 * @param array  $student A row of the list of students.
	 * @param string $kind    The button's kind.
	 * @return string Escaped markup.
	 */
	private static function student_button( array $row, array $student, string $kind ): string {
		return WPCPM_UI::button(
			array(
				'label'   => __( 'Open the student', 'wpcredits-program-manager' ),
				'kind'    => $kind,
				'href'    => (string) add_query_arg( WPCPM_Administrators_Dashboard::ARG_ENROLLMENT, rawurlencode( self::text( $student['key'] ) ), WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_STUDENTS ) ),
				'context' => self::name( $row ),
				'side'    => 'front',
			)
		);
	}

	/**
	 * The presses a registration's state allows.
	 *
	 * @param array $row  A row of `read()`.
	 * @param bool  $read Whether its answers stand beside them: only there is one marked as spam, or one held added.
	 * @return array[] Each `action`, `label`, `kind` and `confirm` ('' for no question).
	 */
	private static function presses( array $row, bool $read = false ): array {
		$press = static function ( string $action, string $label, string $kind, string $confirm = '' ): array {
			return array(
				'action'  => $action,
				'label'   => $label,
				'kind'    => $kind,
				'confirm' => $confirm,
			);
		};

		if ( self::NEEDS === $row['set'] ) {
			$add = $press( WPCPM_Student_Registrations_Tab::ACTION_WRITE, $row['held'] ? __( 'Add now', 'wpcredits-program-manager' ) : __( 'Try again', 'wpcredits-program-manager' ), 'primary' );

			if ( $read ) {
				return array( $add, $press( WPCPM_Student_Registrations_Tab::ACTION_SPAM, __( 'Mark as spam', 'wpcredits-program-manager' ), 'danger' ) );
			}

			return $row['held'] ? array() : array( $add );
		}

		if ( self::SPAM !== $row['set'] ) {
			return array();
		}

		return array(
			$press( WPCPM_Student_Registrations_Tab::ACTION_RESTORE, __( 'Put back', 'wpcredits-program-manager' ), 'secondary' ),
			$press( WPCPM_Student_Registrations_Tab::ACTION_DELETE, __( 'Delete for good', 'wpcredits-program-manager' ), 'danger', WPCPM_Student_Registrations_Tab::delete_question( $row['post'] ) ),
		);
	}

	/**
	 * One press as a form with its button.
	 *
	 * @param array    $row   A row of `read()`.
	 * @param array    $press One of `presses()`.
	 * @param string   $kind  The button's kind.
	 * @param callable $back  Prints the fields that bring the press back.
	 * @return string Escaped markup.
	 */
	private static function press( array $row, array $press, string $kind, callable $back ): string {
		$button = WPCPM_UI::button(
			array(
				'label'   => $press['label'],
				'kind'    => $kind,
				'context' => self::name( $row ),
				'side'    => 'front',
			)
		);

		ob_start();
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Working', 'wpcredits-program-manager' ),
			'' !== $press['confirm'] ? ' data-wpcpm-confirm="' . esc_attr( $press['confirm'] ) . '"' : ''
		);
		self::hidden( $row, $press['action'], $back );

		return (string) ob_get_clean() . $button . '</form>';
	}

	/**
	 * Print what a press sends: its own nonce, which registration, and the way back.
	 *
	 * @param array    $row    A row of `read()`.
	 * @param string   $action The press.
	 * @param callable $back   Prints the fields that bring the press back.
	 */
	private static function hidden( array $row, string $action, callable $back ): void {
		echo WPCPM_UI::nonce( $action . '_' . $row['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( WPCPM_Student_Registrations_Tab::FIELD_REGISTRATION ), (int) $row['id'] );
		call_user_func( $back );
	}

	/**
	 * Print the fields that bring a press back to the list as it stood, or to the registration's own page.
	 *
	 * @param array $chosen `chosen()`, with ARG_ONE for a registration's own page.
	 */
	private static function way_back( array $chosen ): void {
		$show = (string) $chosen[ self::ARG_SHOW ];
		unset( $chosen[ self::ARG_SHOW ] );

		WPCPM_Return::view_field( self::VIEW, '', $show, $chosen );
	}

	/*
	 * The card on Overview
	 * --------------------------------------------------------------------
	 */

	/**
	 * Registrations to check, a queue of Overview's Waiting for you: the ones that could not be added and the ones held,
	 * the one that waited longest first, each with why and its press (`card_rows()`). Overview draws it only when there is one.
	 *
	 * @param array[] $rows `needing()`.
	 */
	public static function render_card( array $rows ): void {
		$total = count( $rows );
		$count = self::real( $rows );
		$title = __( 'Registrations to check', 'wpcredits-program-manager' );
		$label = __( 'Open Registrations', 'wpcredits-program-manager' );
		$lead  = '';

		if ( $total > self::CARD_MAX ) {
			/* translators: %s: how many rows a list has. */
			$label = sprintf( _n( 'Show all %s', 'Show all %s', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) );
			/* translators: 1: how many registrations the card shows, 2: how many wait in all. */
			$lead = WPCPM_UI::intro( sprintf( _n( 'The %1$s that have waited longest, of %2$s.', 'The %1$s that have waited longest, of %2$s.', $total, 'wpcredits-program-manager' ), number_format_i18n( self::CARD_MAX ), number_format_i18n( $total ) ), 'muted' );
		}

		$screen = array(
			'label'   => $label,
			'href'    => self::address( self::NEEDS, '', '' ),
			/* translators: %s: the card's title. */
			'context' => sprintf( __( 'for the %s card', 'wpcredits-program-manager' ), $title ),
		);

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'    => self::CARD,
					'title'  => $title,
					'help'   => WPCPM_Guide_Jobs::link( 'student-registration', $title ),
					'count'  => $count,
					'open'   => $count > 0,
					/* translators: %s: how many things on the card wait for an Administrator's decision. */
					'state'  => sprintf( _n( '%s waiting', '%s waiting', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
					'action' => $screen,
				)
			)
		);

		if ( 0 === $total ) {
			echo WPCPM_UI::list_empty( __( 'No registration needs you.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		} else {
			$shown = self::card_rows( $rows );
			$first = WPCPM_Test_Institutions::first_real( $shown, 'institution' );

			echo $lead; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			foreach ( $shown as $key => $row ) {
				self::card_item( $row, $key === $first );
			}
		}

		echo WPCPM_UI::fold_foot( $screen['href'], $screen['label'], $screen['context'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_foot().
		WPCPM_Dashboard_Card::close();
	}

	/**
	 * The registrations the card draws: all of them while they fit, in the order they waited. A longer list is cut, and
	 * then a real registration never gives its place to one of a test school, which the card's number leaves out: the real
	 * ones first, then as many of the test ones as there is room for.
	 *
	 * @param array[] $rows `needing()`.
	 * @return array[]
	 */
	private static function card_rows( array $rows ): array {
		if ( count( $rows ) <= self::CARD_MAX ) {
			return $rows;
		}

		$tests = array_filter( $rows, static fn( array $row ): bool => ! empty( $row['test'] ) );

		return array_slice( array_merge( array_diff_key( $rows, $tests ), $tests ), 0, self::CARD_MAX );
	}

	/**
	 * One registration on the card as a line (1.123.145): who, how long the student waits, and where it got to. It opens
	 * on from where and when it came, why it needs somebody, its press, which comes back to the card, and the way to its
	 * own page. Open are the first of the card and the one the last press was made on.
	 *
	 * @param array $row   One of `needing()`.
	 * @param bool  $first Whether it is the first of the card.
	 */
	private static function card_item( array $row, bool $first ): void {
		list( $words, $tone, $sentence ) = self::got_to( $row, null );

		WPCPM_Dashboard_Card::waiting_item(
			array(
				'name'  => self::name( $row ),
				'since' => $row['at'],
				'state' => $words,
				'tone'  => $tone,
				'open'  => $first || WPCPM_Dashboard_Card::names( 'wpcpm-' . self::CARD, $row['id'] ),
			),
			static function () use ( $row, $sentence ): void {
				$sent    = WPCPM_Dates::day( $row['at'] );
				$facts   = array();
				$presses = array();

				if ( '' !== $row['school'] ) {
					$facts[] = array( 'html' => WPCPM_UI::breakable( $row['school'] ) . WPCPM_Test_Institutions::mark( $row['institution'], WPCPM_Test_Institutions::MARK_DASHBOARD ) );
				}

				if ( '' !== $sent ) {
					/* translators: %s: the day a registration form was sent. */
					$facts[] = sprintf( __( 'Sent %s', 'wpcredits-program-manager' ), $sent );
				}

				foreach ( self::presses( $row ) as $one ) {
					$presses[] = self::press(
						$row,
						$one,
						'secondary',
						static function () use ( $row ): void {
							WPCPM_Return::field( WPCPM_Return::DASHBOARD, self::CARD, $row['id'] );
						}
					);
				}

				$presses[] = self::form_button( $row, self::one_url( $row['id'] ), 'secondary' );

				echo WPCPM_UI::item_open( 'wpcpm-registration' ) . WPCPM_UI::facts_line( $facts ) . ( '' !== $sentence ? WPCPM_UI::intro( $sentence ) : '' ) . WPCPM_UI::actions( $presses ) . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, press() and form_button().
			}
		);
	}

	/*
	 * One registration
	 * --------------------------------------------------------------------
	 */

	/**
	 * One registration's own page: where it got to with its presses, then every answer and the consent.
	 *
	 * @param array $row   A row of `read()`.
	 * @param array $frame `render()`'s.
	 */
	private static function render_one( array $row, array $frame ): void {
		$chosen  = self::chosen( self::list_state( get_current_user_id() ) );
		$back    = WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $chosen );
		$student = self::student_of( $row );
		$sent    = WPCPM_Dates::day( $row['at'] );
		$lede    = '<a href="' . esc_url( $back ) . '">' . esc_html__( 'Back to the registrations', 'wpcredits-program-manager' ) . '</a>';

		if ( '' !== $sent ) {
			/* translators: %s: the day a registration form was sent. */
			$lede = esc_html( sprintf( __( 'Sent %s.', 'wpcredits-program-manager' ), $sent ) ) . ' ' . $lede;
		}

		self::render_head( (string) $frame['page_name'], WPCPM_UI::breakable( self::name( $row ) ), $lede );
		self::render_said( $frame );

		echo WPCPM_UI::item_open( 'wpcpm-registration' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		self::render_facts( self::facts( $row, $student, $chosen ), __( 'What happened', 'wpcredits-program-manager' ) );

		if ( null !== $student ) {
			echo WPCPM_UI::actions( array( self::student_button( $row, $student, 'secondary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		echo self::stages( $row, $student ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::stages().
		self::render_decide( $row, $chosen );

		$answers = array();

		// A form filed under an earlier one keeps no answers of its own.
		if ( array() !== WPCPM_Student_Registration::fields_of( $row['post'] ) ) {
			foreach ( WPCPM_Student_Registrations_Tab::answers( WPCPM_Student_Registration::fields_of( $row['post'] ), WPCPM_Test_Institutions::test_ids() ) as $answer ) {
				$day       = 'date' === $answer[2] ? WPCPM_Dates::day( $answer[1] ) : '';
				$text      = '' !== $day ? $day : $answer[1];
				$answers[] = array( $answer[0], '' !== $text ? nl2br( esc_html( $text ) ) : null, __( 'No answer', 'wpcredits-program-manager' ) );
			}
		}

		echo WPCPM_UI::heading( __( 'Answers', 'wpcredits-program-manager' ), 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		if ( array() === $answers ) {
			echo WPCPM_UI::intro( __( 'No answers are kept: the address had sent a registration before this one.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		} else {
			self::render_facts( $answers, __( 'Answers', 'wpcredits-program-manager' ) );
		}

		echo WPCPM_UI::heading( __( 'Consent', 'wpcredits-program-manager' ), 'h2' ) . WPCPM_UI::intro( WPCPM_Student_Registrations_Tab::consent_line( $row['post'] ), 'muted' ) . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The three steps from a registration to an enrolled student, and which is the one now (1.123.175).
	 *
	 * @param array      $row     A row of `read()`.
	 * @param array|null $student `student_of()`.
	 * @return string Escaped markup; '' for spam, for one no link can confirm any more, and for one whose student is
	 *                gone or did not go on.
	 */
	private static function stages( array $row, ?array $student ): string {
		$at    = array(
			self::UNCONFIRMED => 0,
			self::WAITING     => 1,
			self::NEEDS       => 1,
		)[ $row['set'] ] ?? -1;
		$state = self::text( $student['state'] ?? '' );

		if ( self::ALL === $row['set'] && WPCPM_Enrollment_States::REGISTERED === $state ) {
			$at = 2;
		} elseif ( self::ALL === $row['set'] && in_array( $state, array( WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::GRADUATED ), true ) ) {
			$at = 3;
		}

		$confirms = __( 'The link in their email works for three days.', 'wpcredits-program-manager' );

		if ( WPCPM_Student_Registration::STATE_PUBLISHING === $row['state'] ) {
			$confirms = __( 'The student gets an email with a link to confirm. The site sends it within the hour.', 'wpcredits-program-manager' );
		} elseif ( 0 === $at ) {
			$fate     = WPCPM_Student_Registration::link_fate( $row['post'] )['fate'];
			$confirms = 'later' === $fate ? __( 'The email with the link is not sent yet. The site tries again every hour.', 'wpcredits-program-manager' ) : $confirms;
			$at       = in_array( $fate, array( 'works', 'later' ), true ) ? 0 : -1;
		}

		$adds = __( 'This happens by itself. You get the email "New student registered".', 'wpcredits-program-manager' );

		if ( self::NEEDS === $row['set'] ) {
			$adds = $row['held'] ? __( 'The site holds this one for you. Press Add now if the student is real.', 'wpcredits-program-manager' ) : __( 'The site could not do it. Read why above, then press Try again.', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::stages_at(
			$at,
			array(
				array(
					'title' => __( 'They confirm their address', 'wpcredits-program-manager' ),
					'says'  => $confirms,
				),
				array(
					'title' => __( 'The site adds them', 'wpcredits-program-manager' ),
					'says'  => $adds,
				),
				array(
					'title' => __( 'You enroll them', 'wpcredits-program-manager' ),
					'says'  => __( 'Press Enroll on the student\'s page. The site sends the welcome email.', 'wpcredits-program-manager' ),
				),
			)
		);
	}

	/**
	 * What is known of a registration beside its answers.
	 *
	 * @param array      $row     A row of `read()`.
	 * @param array|null $student `student_of()`.
	 * @param array      $chosen  `chosen()`.
	 * @return array[] Each a label, its value as escaped markup, and the words for none.
	 */
	private static function facts( array $row, ?array $student, array $chosen ): array {
		$outcome = WPCPM_Student_Registration::outcome_of( $row['post'] );
		$none    = __( 'Not recorded', 'wpcredits-program-manager' );
		$facts   = array( array( __( 'What happened', 'wpcredits-program-manager' ), self::what( $row, $student, $chosen ), $none ) );

		if ( (int) $outcome['tries'] > 0 && in_array( $row['set'], array( self::WAITING, self::NEEDS ), true ) ) {
			$tried = sprintf(
				/* translators: 1: how many tries have been made, 2: the date and time of the last try. */
				_n( 'Tried %1$s time, last on %2$s.', 'Tried %1$s times, last on %2$s.', (int) $outcome['tries'], 'wpcredits-program-manager' ),
				number_format_i18n( (int) $outcome['tries'] ),
				WPCPM_Dates::moment( $outcome['tried_at'] )
			);
			$facts[] = array( __( 'Tries', 'wpcredits-program-manager' ), esc_html( $tried ), $none );
		}

		// Among the answers already, where they are kept.
		if ( array() === WPCPM_Student_Registration::fields_of( $row['post'] ) ) {
			$facts[] = array( __( 'Email address', 'wpcredits-program-manager' ), '' !== $row['email'] ? WPCPM_UI::breakable( $row['email'] ) : null, $none );
		}

		return $facts;
	}

	/**
	 * A key and value table.
	 *
	 * @param array[] $rows    Each a label, its value as escaped markup or null for none, and the words for none.
	 * @param string  $caption The table's name for a screen reader.
	 */
	private static function render_facts( array $rows, string $caption ): void {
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
			array( $label, $value ),
			array(
				'keyvalue' => true,
				'caption'  => $caption,
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $row[0] ) );
			$out .= null === $row[1] ? WPCPM_UI::cell( $value, esc_html( $row[2] ), 'empty' ) : WPCPM_UI::cell( $value, $row[1] );
			$out .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in the parts.
	}

	/**
	 * The presses of one registration, on its own page: each comes back to it.
	 *
	 * @param array $row    A row of `read()`.
	 * @param array $chosen `chosen()`.
	 */
	private static function render_decide( array $row, array $chosen ): void {
		$chosen   += array( self::ARG_ONE => (string) $row['id'] );
		$decisions = array();

		foreach ( self::presses( $row, true ) as $press ) {
			$decisions[] = array(
				'key'        => $press['action'],
				'label'      => $press['label'],
				'kind'       => $press['kind'],
				'confirm'    => $press['confirm'],
				'form_attrs' => array(
					'method'          => 'post',
					'action'          => admin_url( 'admin-post.php' ),
					'data-wpcpm-once' => true,
					'data-wpcpm-busy' => __( 'Working', 'wpcredits-program-manager' ),
				),
				'hidden'     => static function () use ( $row, $press, $chosen ): void {
					self::hidden(
						$row,
						$press['action'],
						static function () use ( $chosen ): void {
							self::way_back( $chosen );
						}
					);
				},
			);
		}

		if ( array() === $decisions ) {
			return;
		}

		$says = self::purpose( $row['set'] );

		if ( self::NEEDS === $row['set'] ) {
			$says = $row['held']
				? __( 'Add now adds the student at once and emails them, or says why it could not. If the address is registered already, they are emailed that. Mark as spam emails nobody.', 'wpcredits-program-manager' )
				: __( 'Try again adds the student at once and emails them, or says why it could not. If the address is registered already, they are emailed that. Mark as spam emails nobody.', 'wpcredits-program-manager' );
		}

		$area = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-registration-' . $row['id'],
				'level'     => 'h2',
				'side'      => 'front',
				'context'   => self::name( $row ),
				'says'      => $says,
				'waits'     => self::NEEDS === $row['set'],
				'decisions' => $decisions,
			)
		);

		echo $area; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide(); the hidden inputs in hidden().
	}
}
