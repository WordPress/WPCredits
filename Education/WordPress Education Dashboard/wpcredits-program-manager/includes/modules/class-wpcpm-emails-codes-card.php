<?php
/**
 * The card Emails and codes to check, on the page Site checks of Settings.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three short lists that somebody has to go through by hand, each drawn only while it holds something: the welcome emails
 * that may still be owed, the emails that are not recorded as sent, and the certificate codes that differ from the one kept
 * for their track.
 *
 * They hold something only once the site keeps the record of students and mentors: each source reads the site's own
 * enrollments. The card reads and links, and changes nothing. No code, and nothing made of one, is in a row.
 *
 * Overview says how many each holds, and is opened far more often than Site checks, while the lists take half a second to
 * read. So it reads a kept count (`counts()`): reading the lists for Site checks writes it, a change of an enrollment, an
 * email of its student recorded as sent, or a change of a kept code makes old only the numbers it can move, and Overview
 * counts anew only what is old.
 */
final class WPCPM_Emails_Codes_Card {

	/** The card's key: its anchor is `wpcpm-emails-codes`. */
	const CARD = 'emails-codes';

	/** The option that keeps the count: for each list `n`, its number, and `at`, when it was counted, 0 once it is old. */
	const OPT_COUNT = 'wpcpm_emails_codes_count';

	/**
	 * How long a number is good, in seconds: an hour, for what is not heard. That is a row changed in the database by hand,
	 * or a change made in the half second in which a list whose number is old already is counted.
	 */
	private const FRESH = 3600;

	/**
	 * The lists, each with the fields of an enrollment that decide what it holds. An erased name takes its row away. An
	 * erasure never says that it took a code: it names the fields it blanked, of which only the address and the username can
	 * be left when the name reads "Erased" already.
	 */
	private const LISTS = array(
		'owed'   => array( 'state', 'mailed', 'name', 'email', 'username' ),
		'unsent' => array( 'state', 'reason', 'mailed', 'name', 'email', 'username' ),
		'codes'  => array( 'track', 'graduation', 'name', 'email', 'username' ),
	);

	/**
	 * Hook what makes a kept number old: the record's five actions, and a change of the codes kept for the tracks.
	 */
	public static function init(): void {
		add_action( 'wpcpm_enrollment_made', array( __CLASS__, 'on_made' ), 10, 2 );
		add_action( 'wpcpm_enrollment_moved', array( __CLASS__, 'on_moved' ), 10, 0 );
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'on_changed' ), 10, 2 );
		add_action( 'wpcpm_enrollment_mailed', array( __CLASS__, 'on_mailed' ), 10, 2 );
		add_action( 'wpcpm_enrollment_removed', array( __CLASS__, 'on_removed' ), 10, 0 );

		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
			add_action( $hook . WPCPM_Certificate_Codes::OPT, array( __CLASS__, 'on_codes' ), 10, 0 );
		}
	}

	/**
	 * `wpcpm_enrollment_made`: a new enrollment is in no list, but one made closed, whose email was never recorded.
	 *
	 * @param mixed $key   The enrollment's key.
	 * @param mixed $state Its state.
	 */
	public static function on_made( $key, $state ): void {
		unset( $key );

		if ( ! WPCPM_Enrollment_States::is_current( $state ) ) {
			self::make_old( array( 'unsent' ) );
		}
	}

	/**
	 * `wpcpm_enrollment_moved`: the state, and with it the reason, decides both lists of emails.
	 */
	public static function on_moved(): void {
		self::make_old( array( 'owed', 'unsent' ) );
	}

	/**
	 * `wpcpm_enrollment_changed`: the lists that read one of the fields changed. A saved report changes none of them.
	 *
	 * @param mixed $key     The enrollment's key.
	 * @param mixed $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 */
	public static function on_changed( $key, $changes ): void {
		unset( $key );

		$old = array();

		foreach ( self::LISTS as $list => $fields ) {
			if ( array() !== array_intersect( $fields, array_keys( (array) $changes ) ) ) {
				$old[] = $list;
			}
		}

		self::make_old( $old );
	}

	/**
	 * `wpcpm_enrollment_mailed`: a welcome recorded as sent is owed no more, and an email of leaving or a certificate email
	 * is recorded, or its record taken off at a Reopen. The notice of a new registration is in neither list.
	 *
	 * @param mixed $key    The enrollment's key.
	 * @param mixed $emails The keys of the emails.
	 */
	public static function on_mailed( $key, $emails ): void {
		unset( $key );

		$old = array();

		foreach ( (array) $emails as $email ) {
			if ( WPCPM_Enrollment_Emails::REGISTERED !== $email ) {
				$old[] = WPCPM_Enrollment_Emails::WELCOME === $email ? 'owed' : 'unsent';
			}
		}

		self::make_old( $old );
	}

	/**
	 * `wpcpm_enrollment_removed`: a removed enrollment is in no list.
	 */
	public static function on_removed(): void {
		self::make_old( array_keys( self::LISTS ) );
	}

	/**
	 * A code kept for a track, changed or taken away: each student's own code is compared with it.
	 */
	public static function on_codes(): void {
		self::make_old( array( 'codes' ) );
	}

	/**
	 * The number of each list, for Overview: the one kept, and for a list whose number is old or was never counted, that
	 * list alone read anew and its number kept.
	 *
	 * @return array{owed: int, unsent: int, codes: int} Zeros while the site does not keep the record.
	 */
	public static function counts(): array {
		$out = array_fill_keys( array_keys( self::LISTS ), 0 );

		if ( ! self::on_site() ) {
			return $out;
		}

		$kept = self::kept();
		$new  = array();

		foreach ( array_keys( $out ) as $list ) {
			if ( time() - ( $kept[ $list ]['at'] ?? 0 ) < self::FRESH ) {
				$out[ $list ] = $kept[ $list ]['n'];
				continue;
			}

			$new[ $list ] = self::read_list( $list );
			$out[ $list ] = count( $new[ $list ] );
		}

		self::keep( $new, $kept );

		return $out;
	}

	/**
	 * Keep the number of each list just read, counted now. The others keep what the table has for them, and so does a list
	 * whose time there is no longer the one it had before the lists were read: another request changed or counted it since.
	 *
	 * @param array $lists  Some of the lists, each as it was read.
	 * @param array $before `kept()`, from before they were read.
	 */
	private static function keep( array $lists, array $before ): void {
		if ( array() === $lists ) {
			return;
		}

		$kept = self::kept_now();
		$new  = $kept;

		foreach ( $lists as $list => $rows ) {
			if ( ( $kept[ $list ]['at'] ?? null ) === ( $before[ $list ]['at'] ?? null ) ) {
				$new[ $list ] = array(
					'n'  => count( $rows ),
					'at' => time(),
				);
			}
		}

		if ( $new !== $kept ) {
			update_option( self::OPT_COUNT, $new, false );
		}
	}

	/**
	 * Make some numbers old, so the next Overview counts those lists anew. Nothing is written for a number that is old
	 * already, so many emails sent one after another cost one write.
	 *
	 * @param string[] $lists Keys of `LISTS`.
	 */
	private static function make_old( array $lists ): void {
		if ( array() === $lists ) {
			return;
		}

		$kept = self::kept_now();
		$old  = $kept;

		foreach ( array_intersect( $lists, array_keys( $kept ) ) as $list ) {
			$old[ $list ]['at'] = 0;
		}

		if ( $old !== $kept ) {
			update_option( self::OPT_COUNT, $old, false );
		}
	}

	/**
	 * What the option keeps in the table now, for a write: the whole option is written, so one made from this request's
	 * older copy would put back what another request has changed since. Dropped first are that copy, and this request's
	 * note that the option is not there.
	 *
	 * @return array<string, array{n: int, at: int}>
	 */
	private static function kept_now(): array {
		wp_cache_delete( self::OPT_COUNT, 'options' );

		$absent = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $absent ) && isset( $absent[ self::OPT_COUNT ] ) ) {
			unset( $absent[ self::OPT_COUNT ] );
			wp_cache_set( 'notoptions', $absent, 'options' );
		}

		return self::kept();
	}

	/**
	 * What the option keeps, each number and time a whole number; a list it does not hold whole is not in it.
	 *
	 * @return array<string, array{n: int, at: int}>
	 */
	private static function kept(): array {
		$out = array();

		foreach ( array_intersect_key( (array) get_option( self::OPT_COUNT, array() ), self::LISTS ) as $list => $one ) {
			if ( is_array( $one ) && isset( $one['n'], $one['at'] ) ) {
				$out[ $list ] = array(
					'n'  => (int) $one['n'],
					'at' => (int) $one['at'],
				);
			}
		}

		return $out;
	}

	/**
	 * Whether the site keeps the record of students and mentors: until it does, the three sources hold nothing.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The three lists, read anew, and their numbers kept, so what somebody has just put right is gone from Overview after
	 * they looked at Site checks. That takes half a second on a program of some hundred students, since the codes' one
	 * opens every imported code that is still kept: ask only where the lists are shown.
	 *
	 * @return array{owed: array[], unsent: array[], codes: array[]} Each row holds `name` and `key`, the enrollment's; one
	 *               of `unsent` also `email`, the email's name, and one of `codes` also `track`, the track's name.
	 */
	public static function read(): array {
		$lists = array_fill_keys( array_keys( self::LISTS ), array() );

		if ( self::on_site() ) {
			$kept = self::kept();

			foreach ( array_keys( $lists ) as $list ) {
				$lists[ $list ] = self::read_list( $list );
			}

			self::keep( $lists, $kept );
		}

		return $lists;
	}

	/**
	 * One of the lists, read anew.
	 *
	 * @param string $list A key of `LISTS`.
	 * @return array[]
	 */
	private static function read_list( string $list ): array {
		if ( 'codes' === $list ) {
			return self::codes();
		}

		if ( ! class_exists( 'WPCPM_Enrollment_Emails' ) ) {
			return array();
		}

		return self::rows( 'owed' === $list ? WPCPM_Enrollment_Emails::doubtful() : WPCPM_Enrollment_Emails::unsent() );
	}

	/**
	 * How many rows the lists hold together.
	 *
	 * @param array $lists `read()`.
	 * @return int
	 */
	public static function count( array $lists ): int {
		return array_sum( array_map( 'count', array_intersect_key( $lists, array_flip( array( 'owed', 'unsent', 'codes' ) ) ) ) );
	}

	/**
	 * How many each list holds, a sentence each, for Overview's line.
	 *
	 * @param array $counts `counts()`.
	 * @return string '' while every list is empty.
	 */
	public static function words( array $counts ): string {
		$owed   = (int) ( $counts['owed'] ?? 0 );
		$unsent = (int) ( $counts['unsent'] ?? 0 );
		$codes  = (int) ( $counts['codes'] ?? 0 );
		$words  = array();

		if ( $owed > 0 ) {
			$words[] = sprintf(
				/* translators: %s: a number of emails. */
				_n( '%s welcome email may still be owed.', '%s welcome emails may still be owed.', $owed, 'wpcredits-program-manager' ),
				number_format_i18n( $owed )
			);
		}

		if ( $unsent > 0 ) {
			$words[] = sprintf(
				/* translators: %s: a number of emails. */
				_n( '%s email is not recorded as sent.', '%s emails are not recorded as sent.', $unsent, 'wpcredits-program-manager' ),
				number_format_i18n( $unsent )
			);
		}

		if ( $codes > 0 ) {
			$words[] = sprintf(
				/* translators: %s: a number of certificate codes. */
				_n( '%s certificate code differs from the one kept.', '%s certificate codes differ from the ones kept.', $codes, 'wpcredits-program-manager' ),
				number_format_i18n( $codes )
			);
		}

		return implode( ' ', $words );
	}

	/**
	 * The card's name.
	 *
	 * @return string
	 */
	public static function title(): string {
		return __( 'Emails and codes to check', 'wpcredits-program-manager' );
	}

	/**
	 * Draw the card, or nothing while every list is empty.
	 *
	 * @param array  $lists `read()`.
	 * @param string $page  The address of the page it stands on, not escaped: the lists' pages open there.
	 */
	public static function render( array $lists, string $page ): void {
		$count = self::count( $lists );

		if ( 0 === $count ) {
			return;
		}

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'   => self::CARD,
					'title' => __( 'Emails and codes to check', 'wpcredits-program-manager' ),
					'help'  => WPCPM_Guide_Jobs::link( 'emails-codes', self::title() ),
					'count' => $count,
					'open'  => false,
					/* translators: %s: how many emails and certificate codes the card lists. */
					'state' => sprintf( __( '%s to check', 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
				)
			)
		);

		self::render_list(
			'owed',
			$lists,
			__( 'Welcome emails that may still be owed', 'wpcredits-program-manager' ),
			esc_html__( 'These students are enrolled with no mentor, and no welcome email was sent. It goes out by itself when a student gets a mentor. To send it now, open the student and press Send the welcome email.', 'wpcredits-program-manager' ),
			$page
		);
		self::render_list(
			'unsent',
			$lists,
			__( 'Emails not recorded as sent', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: 1: the opening link tag to the log of the emails, 2: the closing link tag. */
				esc_html__( 'These students left or graduated, and the email that says so is not recorded as sent. Look in %1$sthe email log%2$s first. If it is not there, nothing on the site sends it again: write to the student yourself, with the words under Emails on the Administrator Dashboard, and copy the people the email copies.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( WPCPM_Administrators_Cards::email_log_url() ) . '">',
				'</a>'
			),
			$page,
			'email',
			__( 'Email', 'wpcredits-program-manager' )
		);
		self::render_list(
			'codes',
			$lists,
			__( 'Certificate codes that differ', 'wpcredits-program-manager' ),
			esc_html__( 'Each student\'s own code differs from the one kept for the track. The student\'s own code stays the one shown on the Student Report Card.', 'wpcredits-program-manager' ),
			$page,
			'track',
			__( 'Track', 'wpcredits-program-manager' )
		);

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * One of the lists: its name, what to do about it, and its rows, twenty a page. A student's name opens them on the
	 * Students page.
	 *
	 * @param string $list  A key of `read()`.
	 * @param array  $lists `read()`.
	 * @param string $title Its name.
	 * @param string $words What to do, escaped, with its link where it has one.
	 * @param string $page  The page's address, not escaped.
	 * @param string $also  A third column's key in a row, or ''.
	 * @param string $label That column's name.
	 */
	private static function render_list( string $list, array $lists, string $title, string $words, string $page, string $also = '', string $label = '' ): void {
		$rows = isset( $lists[ $list ] ) && is_array( $lists[ $list ] ) ? $lists[ $list ] : array();

		if ( array() === $rows ) {
			return;
		}

		$id      = 'wpcpm-' . self::CARD . '-' . $list;
		$columns = array(
			'name' => array(
				'key'    => 'student',
				'label'  => __( 'Student', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			'key'  => array(
				'key'   => 'reference',
				'label' => __( 'Reference', 'wpcredits-program-manager' ),
				'kind'  => 'token',
			),
		);

		if ( '' !== $also ) {
			$columns[ $also ] = array(
				'key'   => $also,
				'label' => $label,
				'kind'  => 'text',
			);
		}

		$state   = WPCPM_List_State::read( 'wpcpm_check_' . $list, array(), '', 'asc', null, get_current_user_id() );
		$slice   = WPCPM_List_State::slice( $rows, $state );
		$out     = WPCPM_UI::heading( $title, 'h4', $id ) . WPCPM_UI::intro( '', 'muted', '', $words ) . WPCPM_UI::table_open( array_values( $columns ), array( 'labelledby' => $id ) );
		$address = static function ( array $args ) use ( $page ): string {
			return WPCPM_List_State::address( $page, $args ) . '#wpcpm-' . self::CARD;
		};

		foreach ( $slice['rows'] as $row ) {
			$out .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$out .= WPCPM_UI::cell( $column, 'name' === $key ? self::student( $row ) : esc_html( (string) ( $row[ $key ] ?? '' ) ) );
			}

			$out .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close() . WPCPM_List_State::paging( $title, $state, $slice, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in student() and by esc_html() above.
	}

	/**
	 * A student's name, linked to the student on the Students page; the name alone where the dashboard has no page.
	 *
	 * @param array $row A row of a list.
	 * @return string Escaped.
	 */
	private static function student( array $row ): string {
		$key  = (string) $row['key'];
		$name = '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $key;
		$page = (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_STUDENTS );

		if ( '' === $page ) {
			return WPCPM_UI::breakable( $name );
		}

		$href = add_query_arg( rawurlencode( WPCPM_Administrators_Dashboard::ARG_ENROLLMENT ), rawurlencode( $key ), $page );

		return '<a href="' . esc_url( $href ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
	}

	/**
	 * The emails' lists as rows: the student's name, the enrollment's key and, where the list says it, the email's name in
	 * Emails.
	 *
	 * @param array $entries Each enrollment's key with its `name`, and `email` where the list has one.
	 * @return array[]
	 */
	private static function rows( array $entries ): array {
		$rows = array();

		foreach ( $entries as $key => $entry ) {
			$email  = is_array( $entry ) && isset( $entry['email'] ) && class_exists( 'WPCPM_Mail_Catalog' ) ? WPCPM_Mail_Catalog::get( (string) $entry['email'] ) : null;
			$rows[] = array(
				'key'   => trim( (string) $key ),
				'name'  => is_array( $entry ) && isset( $entry['name'] ) ? (string) $entry['name'] : '',
				'email' => is_array( $email ) && isset( $email['label'] ) ? (string) $email['label'] : '',
			);
		}

		return $rows;
	}

	/**
	 * The enrollments whose own certificate code differs from the one kept for its track.
	 *
	 * @return array[]
	 */
	private static function codes(): array {
		if ( ! is_callable( array( 'WPCPM_Certificate_Codes', 'compare_imported' ) ) ) {
			return array();
		}

		$found  = WPCPM_Certificate_Codes::compare_imported();
		$view   = array() !== $found && class_exists( 'WPCPM_People_Views' ) ? (array) WPCPM_People_Views::list_view() : array();
		$people = isset( $view['enrollments'] ) && is_array( $view['enrollments'] ) ? $view['enrollments'] : array();
		$rows   = array();

		foreach ( $found as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'], $row['track'] ) || ! is_scalar( $row['key'] ) || ! is_scalar( $row['track'] ) ) {
				continue;
			}

			$key    = (string) $row['key'];
			$name   = $people[ $key ]['name'] ?? '';
			$rows[] = array(
				'key'   => $key,
				'name'  => is_scalar( $name ) ? (string) $name : '',
				'track' => self::track_name( (string) $row['track'] ),
			);
		}

		return $rows;
	}

	/**
	 * A track's name: the program's name for the live row whose key it is, else that row's label, else the key itself.
	 *
	 * @param string $track The track's key.
	 * @return string
	 */
	private static function track_name( string $track ): string {
		$labels = class_exists( 'WPCPM_Program' ) ? (array) WPCPM_Program::labels() : array();
		$live   = class_exists( 'WPCPM_Tracks' ) ? (array) WPCPM_Tracks::live() : array();

		foreach ( $live as $status => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) || (string) $row['key'] !== $track ) {
				continue;
			}

			foreach ( array( $labels[ $status ] ?? '', $row['label'] ?? '' ) as $name ) {
				if ( is_scalar( $name ) && '' !== trim( (string) $name ) ) {
					return trim( (string) $name );
				}
			}
		}

		return $track;
	}
}
