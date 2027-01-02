<?php
/**
 * Administrator Dashboard - the Mentor applications view (1.123.141).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators read what people who want to mentor wrote, and decide, at `?wpcpm_view=mentor-applications`:
 * what the wp-admin Mentors screen's Mentor applications tab held.
 *
 * Needs you comes first, the longest wait on top, since those are the ones a person decides; every other set is one press
 * away, with its count. A row says where the application is and leads to its page, which holds its answers, its history
 * and its decisions. The applicants who wait for the course can be made mentors several at once
 * (`WPCPM_Mentor_Applications_Bulk_View`).
 *
 * The applications are `WPCPM_Mentor_Application`'s, and what each says, what can be decided and what a decision does are
 * `WPCPM_Mentor_Application_Queue`'s: this class draws them. A decision goes back to the page it was made on, which prints
 * its outcome. An application taken for spam is found by no search, as on the tab.
 */
final class WPCPM_Mentor_Applications_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'mentor-applications';

	/** The list's address arguments start with it. */
	const PREFIX = 'wpcpm_mentor_applications';

	/** The set shown, one of SHOW. */
	const ARG_SHOW = 'wpcpm_mentor_applications_show';

	/** Words to find in the name, the address, the username or the reference. */
	const ARG_FIND = 'wpcpm_mentor_applications_find';

	/** The one application shown, by its ID. */
	const ARG_ONE = 'wpcpm_mentor_applications_one';

	/** The argument of Approve on the list: the application's page opens with the question of Approve open. */
	const ARG_APPROVE = 'wpcpm_mentor_applications_approve';

	/** The ones an Administrator has to decide. */
	const NEEDS = 'needs';

	/** Selected, and waiting for the mentors' course. */
	const COURSE = 'course';

	/** Every application but the ones taken for spam. */
	const ALL = 'all';

	/** The four that are closed. */
	const MADE     = 'made';
	const LAPSED   = 'lapsed';
	const DECLINED = 'declined';
	const SPAM     = 'spam';

	/** Two parts of the first set: those asked for more information, and those that wait for a second opinion. */
	const INFO   = 'info';
	const SECOND = 'second';

	/** The sets, in the filter's order; the first is the one the view opens with. */
	const SHOW = array( self::NEEDS, self::INFO, self::SECOND, self::COURSE, self::ALL, self::MADE, self::LAPSED, self::DECLINED, self::SPAM );

	/**
	 * The state each part holds. The wp-admin tab had a list for each, so a bookmark can ask for one; Needs you holds
	 * them too, so the filter names a part only while it is the list shown.
	 */
	const PARTS = array(
		self::INFO   => WPCPM_Mentor_Application::STATE_INFO,
		self::SECOND => WPCPM_Mentor_Application::STATE_SECOND,
	);

	/** The card's key on Overview, and with `wpcpm-` its anchor. */
	const CARD = 'mentor-applications';

	/** How many applications the card draws; the list holds them all. */
	const CARD_MAX = 10;

	/**
	 * Every application by its ID, read once for the request.
	 *
	 * @var array[]|null
	 */
	private static $rows = null;

	/**
	 * The program's graduates by their address and by their username, null before the first time one is asked about.
	 *
	 * @var array[]|null
	 */
	private static $graduates = null;

	/**
	 * Forget what was read, so the next drawing reads the site again.
	 */
	public static function forget(): void {
		self::$rows      = null;
		self::$graduates = null;
	}

	/**
	 * Whether the view is the page's: only once the site keeps the mentors' record. Until then the applications are decided
	 * on the wp-admin Mentors screen, in the words of the record they are written to.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The page of one application.
	 *
	 * @param int $id The application.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function one_url( int $id ): string {
		$page = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		return '' === $page ? '' : (string) add_query_arg( self::ARG_ONE, $id, $page );
	}

	/**
	 * The list's address, as other places link to it: a card, an old address, an email.
	 *
	 * @param string $show The set, '' for the one the view opens with.
	 * @param string $find Words to find.
	 * @return string Not escaped.
	 */
	public static function list_url( string $show = '', string $find = '' ): string {
		return self::address( '' === $show ? self::NEEDS : $show, $find );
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
	 * @param bool  $gone  Whether the address asks for an application the site does not hold.
	 */
	private static function render_all( array $frame, bool $gone ): void {
		$show  = self::show();
		$find  = self::asked( self::ARG_FIND );
		$state = self::list_state( $show, get_current_user_id() );
		$here  = self::address( $show, $find, WPCPM_List_State::args( $state ) );

		// A press for several applicants opens its own page in the list's place, to check before it is done.
		if ( WPCPM_Mentor_Applications_Bulk_View::render_check( $here, (string) $frame['page_name'] ) ) {
			return;
		}

		$rows  = self::ordered( self::picked( $show, $find ), $state );
		$page  = WPCPM_List_State::slice( $rows, $state );
		$link  = static function ( array $list_args ) use ( $show, $find ): string {
			return self::address( $show, $find, $list_args );
		};
		$first = self::address( $show, '', WPCPM_List_State::args( $state, array( 'page' => 1 ) ) );
		$field = array(
			'key'   => 'find',
			'id'    => 'wpcpm-mentor-applications-find',
			'name'  => self::ARG_FIND,
			'label' => __( 'Find by name, email address or reference', 'wpcredits-program-manager' ),
			'type'  => 'search',
			'value' => $find,
		);

		self::render_head( (string) $frame['page_name'], esc_html__( 'Mentor applications', 'wpcredits-program-manager' ), esc_html( self::needs_words() ) . ' ' . WPCPM_Settings_View::link( 'mentor-applications', __( 'Change the course link or the deadline', 'wpcredits-program-manager' ) ) );
		self::render_said( $frame, $gone );
		WPCPM_Mentor_Applications_Bulk_View::render_outcome( WPCPM_Mentor_Applications_Bulk_View::is_asked() );
		self::render_bar( $show, $find, $field, $state );
		$without = static function () use ( $first ): string {
			return $first;
		};

		echo WPCPM_UI::chosen( array( $field ), $without, $first ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() === $rows ) {
			$more = self::ALL === $show ? array() : WPCPM_UI::wider( count( self::picked( self::ALL, $find ) ), self::tabs()[ self::ALL ], self::address( self::ALL, $find ) );

			echo WPCPM_UI::none_found( '' === $find ? self::nothing( $show ) : __( 'No application matches.', 'wpcredits-program-manager' ), array( $field ), self::tabs()[ $show ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		self::render_elsewhere( $show, $find );

		$count = count( $rows );
		/* translators: %s: how many mentor applications a list holds. */
		$words = sprintf( _n( '%s application', '%s applications', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );

		echo WPCPM_UI::list_head( $words, '', self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().
		self::render_list( $page['rows'], $show, $state, $page, $link, $rows );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every application, the first one sent first.
	 *
	 * @return array[] By ID, each as `row()` makes it.
	 */
	private static function read(): array {
		if ( null === self::$rows ) {
			self::$rows = self::rows( WPCPM_Mentor_Application::states() );
		}

		return self::$rows;
	}

	/**
	 * The applications in some states.
	 *
	 * @param string[] $states The states.
	 * @return array[] By ID, each as `row()` makes it.
	 */
	private static function rows( array $states ): array {
		$rows = array();

		foreach ( WPCPM_Mentor_Application::listed( $states ) as $post ) {
			$rows[ (int) $post->ID ] = self::row( $post );
		}

		return $rows;
	}

	/**
	 * One application, as the list and its page read it.
	 *
	 * @param WP_Post $post The application.
	 * @return array `id`, `post`, `state`, `set` (the set it is in beside All), `name`, `reference`, `words` (what a search
	 *               looks in) and `at` (when it was sent, Unix).
	 */
	private static function row( WP_Post $post ): array {
		$state     = WPCPM_Mentor_Application::state_of( $post );
		$fields    = WPCPM_Mentor_Application::fields_of( $post );
		$name      = trim( (string) WPCPM_Mentor_Application::name_of( $post ) );
		$reference = (string) WPCPM_Mentor_Application::reference_of( $post );
		$profile   = isset( $fields['profile'] ) && is_scalar( $fields['profile'] ) ? (string) $fields['profile'] : '';
		$sets      = array(
			WPCPM_Mentor_Application::STATE_SELECTED => self::COURSE,
			WPCPM_Mentor_Application::STATE_ACTIVE   => self::MADE,
			WPCPM_Mentor_Application::STATE_LAPSED   => self::LAPSED,
			WPCPM_Mentor_Application::STATE_DECLINED => self::DECLINED,
			WPCPM_Mentor_Application::STATE_SPAM     => self::SPAM,
		);

		return array(
			'id'        => (int) $post->ID,
			'post'      => $post,
			'state'     => $state,
			'set'       => $sets[ $state ] ?? self::NEEDS,
			'name'      => '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ),
			'reference' => $reference,
			'words'     => self::fold( implode( ' ', array( $name, (string) WPCPM_Mentor_Application::email_of( $post ), $profile, $reference ) ) ),
			'at'        => (int) get_post_time( 'U', true, $post ),
		);
	}

	/**
	 * The application an address names.
	 *
	 * @param string $id Its ID as typed.
	 * @return array|null A row of `read()`; null for one the site does not hold.
	 */
	private static function row_of( string $id ): ?array {
		return 1 === preg_match( '/^[1-9][0-9]{0,18}\z/', $id ) ? ( self::read()[ (int) $id ] ?? null ) : null;
	}

	/**
	 * The applications that need an Administrator, the oldest first. Overview asks for these alone, so the others are not
	 * read for it.
	 *
	 * @return WP_Post[]
	 */
	public static function needing(): array {
		return self::shown() ? WPCPM_Mentor_Application::listed( WPCPM_Mentor_Application::open_states() ) : array();
	}

	/**
	 * The page of the mentor each account belongs to, for the applications that made one.
	 *
	 * @return string[] Addresses, not escaped, by account.
	 */
	private static function mentors(): array {
		$page = (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_MENTORS );
		$out  = array();

		foreach ( (array) ( WPCPM_People_Views::list_view()['mentors'] ?? array() ) as $one ) {
			$user = is_array( $one ) ? (int) ( $one['user_id'] ?? 0 ) : 0;

			if ( $user > 0 && ! isset( $out[ $user ] ) && '' !== (string) ( $one['key'] ?? '' ) ) {
				$out[ $user ] = (string) add_query_arg( WPCPM_Administrators_Dashboard::ARG_MENTOR, rawurlencode( (string) $one['key'] ), $page );
			}
		}

		return $out;
	}

	/**
	 * The graduate of the program an applicant is, by the address or the WordPress.org username they gave. Worked out as
	 * the page is drawn and kept nowhere; the graduates are read once for all the applications.
	 *
	 * @param WP_Post $post The application.
	 * @return array Their newest graduated enrollment, as `WPCPM_Graduates::known()` answers it; empty for anybody else.
	 */
	private static function graduate( WP_Post $post ): array {
		if ( null === self::$graduates ) {
			self::$graduates = WPCPM_Graduates::by_contact();
		}

		return WPCPM_Graduates::known( self::$graduates, WPCPM_Mentor_Application::email_of( $post ), WPCPM_Mentor_Application::handle_of( $post ) );
	}

	/**
	 * Whether the applicant can be sent an email: every decision that sends one waits for the address to be confirmed.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function reachable( array $row ): bool {
		return '' !== (string) WPCPM_Mentor_Application::email_of( $row['post'] ) && WPCPM_Mentor_Application::is_confirmed( $row['id'] );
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
	 * The set shown. A search asked in Spam looks in All: it finds none taken for spam.
	 *
	 * @param array|null $from The fields a form posted; null reads the address.
	 * @return string
	 */
	private static function show( ?array $from = null ): string {
		$asked = self::asked( self::ARG_SHOW, $from );

		if ( self::SPAM === $asked && '' !== self::asked( self::ARG_FIND, $from ) ) {
			return self::ALL;
		}

		return in_array( $asked, self::SHOW, true ) ? $asked : self::NEEDS;
	}

	/**
	 * An argument of the list, a view to read, which changes nothing.
	 *
	 * @param string     $name The argument.
	 * @param array|null $from The fields a form posted, whose nonce its handler has checked; null reads the address.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name, ?array $from = null ): string {
		if ( null === $from ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
			$from = $_GET;
		}

		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? trim( sanitize_text_field( wp_unslash( (string) $from[ $name ] ) ) ) : '';
	}

	/**
	 * What the list sorts by, each with its heading and what it holds.
	 *
	 * @return array[] A sort's key => the column's name, then 'text' or 'date'.
	 */
	private static function sorts(): array {
		return array(
			'applied'   => array( __( 'Applied', 'wpcredits-program-manager' ), 'date' ),
			'applicant' => array( __( 'Applicant', 'wpcredits-program-manager' ), 'text' ),
		);
	}

	/**
	 * What the list is sorted by, its page and its rows a page: those that wait open with the longest wait first, the
	 * others with the last one to apply.
	 *
	 * @param string     $show    The set shown.
	 * @param int        $user_id The reader whose rows a page are read and kept.
	 * @param array|null $from    The fields a form posted; null reads the address.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( string $show, int $user_id, ?array $from = null ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts() ), 'applied', in_array( $show, array( self::NEEDS, self::INFO, self::SECOND, self::COURSE ), true ) ? 'asc' : 'desc', $from, $user_id );
	}

	/**
	 * The address of the list with a reader's choices: the set (left out when it is the first), the search, then the
	 * sort, the page and the rows.
	 *
	 * @param string $show      The set shown.
	 * @param string $find      Words to find.
	 * @param array  $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, array $list_args = array() ): string {
		return WPCPM_List_State::address(
			(string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
			array(
				self::ARG_SHOW => self::NEEDS === $show ? '' : $show,
				self::ARG_FIND => $find,
			) + $list_args
		);
	}

	/**
	 * The list a press for several was made on, as it stood: built from the choices its form carried, never from an
	 * address.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	public static function address_from( array $from ): string {
		$show = self::show( $from );

		return self::address( $show, self::asked( self::ARG_FIND, $from ), WPCPM_List_State::args( self::list_state( $show, 0, $from ) ) );
	}

	/**
	 * Every application the choices of a press leave, on every page of its list, that can be selected.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[] IDs, in the list's order.
	 */
	public static function keys( array $from ): array {
		$show = self::show( $from );

		return array_map( 'strval', array_keys( self::cans( self::ordered( self::picked( $show, self::asked( self::ARG_FIND, $from ) ), self::list_state( $show, 0, $from ) ) ) ) );
	}

	/**
	 * What each of some applications can be selected for.
	 *
	 * @param array[] $rows Rows of `read()`.
	 * @return array[] By ID, its actions; none for a row that takes none.
	 */
	private static function cans( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$can = WPCPM_Mentor_Applications_Bulk::can( $row['state'] );

			if ( array() !== $can ) {
				$out[ $row['id'] ] = $can;
			}
		}

		return $out;
	}

	/**
	 * A set's applications that match the search.
	 *
	 * @param string $show The set.
	 * @param string $find Words to find, '' for every one.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find ): array {
		$words = self::fold( $find );

		return array_values(
			array_filter(
				self::read(),
				static function ( array $row ) use ( $show, $words ): bool {
					$set = ( self::PARTS[ $show ] ?? '' ) === $row['state'] ? $show : $row['set'];
					$in  = self::ALL === $show ? self::SPAM !== $row['set'] : $show === $set;

					return $in && ( '' === $words || false !== strpos( $row['words'], $words ) );
				}
			)
		);
	}

	/**
	 * The rows in the order asked.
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
				'applied'   => static function ( array $row ) {
					return $row['at'];
				},
				'applicant' => static function ( array $row ) {
					return self::fold( $row['name'] );
				},
			)
		);
	}

	/**
	 * What the list is narrowed to, sorted by and its page, as its address holds them: a decision and an application's own
	 * page carry them, so both ways back are to the list as it stood.
	 *
	 * @return array<string, string|int>
	 */
	private static function carried(): array {
		$show = self::show();

		return array(
			self::ARG_SHOW => self::NEEDS === $show ? '' : $show,
			self::ARG_FIND => self::asked( self::ARG_FIND ),
		) + WPCPM_List_State::args( self::list_state( $show, get_current_user_id() ) );
	}

	/*
	 * Words
	 * --------------------------------------------------------------------
	 */

	/**
	 * How many applications need an Administrator, for the head.
	 *
	 * @return string
	 */
	private static function needs_words(): string {
		$need = count( self::picked( self::NEEDS, '' ) );

		return 0 === $need
			? __( 'No application needs you.', 'wpcredits-program-manager' )
			/* translators: %s: how many mentor applications an Administrator has to decide. */
			: sprintf( _n( '%s application needs you.', '%s applications need you.', $need, 'wpcredits-program-manager' ), number_format_i18n( $need ) );
	}

	/**
	 * What happens to the ones whose course is pending: by itself, as the settings of the Mentor Status Checker have it,
	 * and by a press.
	 *
	 * @return string
	 */
	private static function course_purpose(): string {
		if ( ! WPCPM_Mentor_Activation::enabled() ) {
			return __( 'Nobody is made a mentor now: Make mentors from applications is off, in Settings under Mentor applications.', 'wpcredits-program-manager' );
		}

		if ( ! WPCPM_Settings::get_value( 'checker_cron_enabled', false ) ) {
			return __( 'When you know that somebody has completed the course, select them and press Make active mentor. They get an invitation.', 'wpcredits-program-manager' );
		}

		return WPCPM_Settings::get_value( 'checker_cron_promotes', false )
			? __( 'Every day the site looks for the course on their WordPress.org profiles, and makes a mentor of each one who has completed it. If you know that somebody has, select them and press Make active mentor. They get an invitation.', 'wpcredits-program-manager' )
			: __( 'Every day the site looks for the course on their WordPress.org profiles. When a row says that it shows, or you know it yourself, select the applicant and press Make active mentor. They get an invitation.', 'wpcredits-program-manager' );
	}

	/**
	 * What to do with a set, in one line beside its count, or what happens with no press. Before it, where a set's number is
	 * counted twice or is left out of All, that it is: the sets do not add up to All without it.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function purpose( string $show ): string {
		switch ( $show ) {
			case self::NEEDS:
				return __( 'Approve asks you once more before it sends the link to the mentors\' course. Review shows the answers and every other decision.', 'wpcredits-program-manager' );
			case self::INFO:
			case self::SECOND:
				return __( 'These are counted under Needs you too. Approve asks you once more before it sends the link to the mentors\' course. Review shows the answers and every other decision.', 'wpcredits-program-manager' );
			case self::COURSE:
				return self::course_purpose();
			case self::MADE:
				return __( 'Press a name to read the application. Open the mentor shows their account and their students.', 'wpcredits-program-manager' );
			case self::LAPSED:
				return __( 'The course did not show in time, or the applicant withdrew. Press a name to read the application, or to approve it after all.', 'wpcredits-program-manager' );
			case self::DECLINED:
				return __( 'Press a name to read the application, or to approve it after all.', 'wpcredits-program-manager' );
			case self::SPAM:
				return __( 'These are not counted under All. Press a name to read the application, or to put it back in the queue.', 'wpcredits-program-manager' );
		}

		return __( 'Applications taken for spam are only under Spam.', 'wpcredits-program-manager' );
	}

	/**
	 * What an empty set says when nothing was looked for.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function nothing( string $show ): string {
		$words = array(
			self::NEEDS    => __( 'No application needs you.', 'wpcredits-program-manager' ),
			self::INFO     => __( 'No application waits for more information.', 'wpcredits-program-manager' ),
			self::SECOND   => __( 'No application waits for a second opinion.', 'wpcredits-program-manager' ),
			self::COURSE   => __( 'Nobody is waiting for the course.', 'wpcredits-program-manager' ),
			self::MADE     => __( 'No application has made a mentor yet.', 'wpcredits-program-manager' ),
			self::LAPSED   => __( 'No application has closed.', 'wpcredits-program-manager' ),
			self::DECLINED => __( 'No application was declined.', 'wpcredits-program-manager' ),
			self::SPAM     => __( 'No application was taken for spam.', 'wpcredits-program-manager' ),
		);

		return $words[ $show ] ?? __( 'Nobody has applied through the form on the site yet.', 'wpcredits-program-manager' );
	}

	/**
	 * An application's state, as a tag.
	 *
	 * @param string $state The state.
	 * @return string[] The words, then the tone.
	 */
	private static function tag( string $state ): array {
		$tags = array(
			WPCPM_Mentor_Application::STATE_NEW      => array( __( 'New', 'wpcredits-program-manager' ), 'blue' ),
			WPCPM_Mentor_Application::STATE_HELD     => array( __( 'Held', 'wpcredits-program-manager' ), 'amber' ),
			WPCPM_Mentor_Application::STATE_INFO     => array( __( 'Asked for more information', 'wpcredits-program-manager' ), '' ),
			WPCPM_Mentor_Application::STATE_SECOND   => array( __( 'Second opinion', 'wpcredits-program-manager' ), 'amber' ),
			WPCPM_Mentor_Application::STATE_SELECTED => array( __( 'Course pending', 'wpcredits-program-manager' ), 'blue' ),
			WPCPM_Mentor_Application::STATE_ACTIVE   => array( __( 'Made a mentor', 'wpcredits-program-manager' ), 'green' ),
			WPCPM_Mentor_Application::STATE_LAPSED   => array( __( 'Closed', 'wpcredits-program-manager' ), '' ),
			WPCPM_Mentor_Application::STATE_DECLINED => array( __( 'Declined', 'wpcredits-program-manager' ), '' ),
			WPCPM_Mentor_Application::STATE_SPAM     => array( __( 'Spam', 'wpcredits-program-manager' ), '' ),
		);

		return $tags[ $state ] ?? array( $state, '' );
	}

	/**
	 * When an application came to where it is: the day under the tag, or a sentence where the day alone would not say it.
	 *
	 * @param array $row A row of `read()`.
	 * @return string '' for one nobody has decided yet.
	 */
	private static function since( array $row ): string {
		$post = $row['post'];

		switch ( $row['state'] ) {
			case WPCPM_Mentor_Application::STATE_INFO:
				return (string) WPCPM_Dates::day( WPCPM_Mentor_Application::last_at( $row['id'], WPCPM_Mentor_Application::EVENT_INFO ) );

			case WPCPM_Mentor_Application::STATE_SECOND:
				return (string) WPCPM_Dates::day( WPCPM_Mentor_Application::last_at( $row['id'], WPCPM_Mentor_Application::EVENT_SECOND ) );

			case WPCPM_Mentor_Application::STATE_SELECTED:
				return WPCPM_Mentor_Application_Queue::age_line( $post, $row['state'] );

			case WPCPM_Mentor_Application::STATE_ACTIVE:
				return 'already' === ( WPCPM_Mentor_Application::airtable_of( $post )['state'] ?? '' )
					? WPCPM_Mentor_Application_Queue::age_line( $post, $row['state'] )
					: (string) WPCPM_Dates::day( WPCPM_Mentor_Application_Queue::activated_time( $post ) );

			case WPCPM_Mentor_Application::STATE_LAPSED:
			case WPCPM_Mentor_Application::STATE_DECLINED:
			case WPCPM_Mentor_Application::STATE_SPAM:
				return (string) WPCPM_Dates::day( WPCPM_Mentor_Application::decided_at( $post ) );
		}

		return '';
	}

	/**
	 * The days of a course that is pending, in as few words as a row of a long list has room for; the application's own
	 * page has the whole sentence. One whose days have not started, or whose course shows, has no day it closes, and the
	 * row names none.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function course_days( array $row ): string {
		$selected = WPCPM_Dates::day( WPCPM_Mentor_Application::last_at( $row['id'], WPCPM_Mentor_Application::EVENT_SELECTED ) );
		$closes   = WPCPM_Mentor_Application::closes_at( $row['post'] );

		if ( 0 === $closes ) {
			/* translators: %s: the day the applicant was approved. */
			return sprintf( __( 'Approved %s', 'wpcredits-program-manager' ), $selected );
		}

		$by = WPCPM_Mentor_Application::closes_by( $row['post'] );

		if ( $by > 0 ) {
			/* translators: 1: the day the applicant was approved, 2: the last day the application closes on, its closing day being over. */
			return sprintf( __( 'Approved %1$s, closes by %2$s', 'wpcredits-program-manager' ), $selected, WPCPM_Dates::day( $by ) );
		}

		/* translators: 1: the day the applicant was approved, 2: the day the application closes. */
		return sprintf( __( 'Approved %1$s, closes %2$s', 'wpcredits-program-manager' ), $selected, WPCPM_Dates::day( $closes ) );
	}

	/**
	 * When somebody whose course is pending was last reminded of it, since their last selection.
	 *
	 * @param array $row A row of `read()`.
	 * @return string '' while nobody was.
	 */
	private static function reminded( array $row ): string {
		$at = WPCPM_Mentor_Reminders::reminded_at( $row['post'] );

		/* translators: %s: the day of the last reminder email. */
		return $at > 0 ? sprintf( __( 'Reminded %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $at ) ) : '';
	}

	/**
	 * What the form's checks found of an application, and what its address waits for. That it waits says something only
	 * while a decision is open; that it was held is the state itself.
	 *
	 * @param array $row A row of `read()`.
	 * @return array[] By the mark's key, its words and the sentence that says what it means.
	 */
	private static function marks( array $row ): array {
		$words = array(
			'duplicate'      => __( 'Possible duplicate', 'wpcredits-program-manager' ),
			'account'        => __( 'Already a mentor', 'wpcredits-program-manager' ),
			'unconfirmed'    => __( 'Address not confirmed', 'wpcredits-program-manager' ),
			'unacknowledged' => __( 'Confirmation link not sent', 'wpcredits-program-manager' ),
		);
		$out   = array();

		foreach ( WPCPM_Mentor_Application_Queue::marks( $row['post'], $row['state'] ) as $mark ) {
			if ( isset( $words[ $mark[0] ] ) && ( self::NEEDS === $row['set'] || in_array( $mark[0], array( 'duplicate', 'account' ), true ) ) ) {
				$out[ $mark[0] ] = array( $words[ $mark[0] ], (string) $mark[2] );
			}
		}

		return $out;
	}

	/**
	 * Where an application is, as a cell of the list: the tag, since when, and what stands in the way.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function where( array $row ): string {
		$lines = array( self::COURSE === $row['set'] ? self::course_days( $row ) : self::since( $row ) );

		if ( self::NEEDS === $row['set'] ) {
			$lines = array_merge( $lines, array_column( self::marks( $row ), 0 ) );
		} elseif ( self::COURSE === $row['set'] ) {
			$course  = WPCPM_Mentor_Application_Queue::course_lines( $row['post'] );
			$lines[] = self::reminded( $row );
			$lines[] = WPCPM_Mentor_Application::course_shows( $row['post'] ) ? $course['check'] : '';
			$lines[] = $course['problem'] ?? '';
		}

		return WPCPM_UI::tag( ...self::tag( $row['state'] ) ) . implode( '', array_map( array( 'WPCPM_UI', 'cell_sub' ), array_values( array_filter( $lines ) ) ) );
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
	 * What the page has to say, then what the last decision did.
	 *
	 * @param array $frame `render()`'s.
	 * @param bool  $gone  Whether the address asks for an application the site does not hold: said when no press says more.
	 */
	private static function render_said( array $frame, bool $gone = false ): void {
		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		$status = WPCPM_Flash::take( WPCPM_Mentor_Application_Queue::FLASH );
		$said   = is_scalar( $status ) ? ( WPCPM_Mentor_Application_Queue::notices()[ sanitize_key( (string) $status ) ] ?? null ) : null;

		if ( null === $said && $gone ) {
			$said = array( 'warning', __( 'That application is no longer kept.', 'wpcredits-program-manager' ) );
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
			self::NEEDS    => __( 'Needs you', 'wpcredits-program-manager' ),
			self::INFO     => __( 'Asked for more information', 'wpcredits-program-manager' ),
			self::SECOND   => __( 'Second opinion', 'wpcredits-program-manager' ),
			self::COURSE   => __( 'Course pending', 'wpcredits-program-manager' ),
			self::ALL      => __( 'All', 'wpcredits-program-manager' ),
			self::MADE     => __( 'Made a mentor', 'wpcredits-program-manager' ),
			self::LAPSED   => __( 'Closed', 'wpcredits-program-manager' ),
			self::DECLINED => __( 'Declined', 'wpcredits-program-manager' ),
			self::SPAM     => __( 'Spam', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the search, in one GET form with one button.
	 *
	 * @param string $show  The set shown.
	 * @param string $find  Words to find.
	 * @param array  $field The search.
	 * @param array  $state `list_state()`.
	 */
	private static function render_bar( string $show, string $find, array $field, array $state ): void {
		$items = array();
		$size  = array_intersect_key( WPCPM_List_State::args( $state, array( 'page' => 1 ) ), array( self::PREFIX . '_rows' => 1 ) );

		foreach ( self::tabs() as $key => $label ) {
			if ( isset( self::PARTS[ $key ] ) && $show !== $key ) {
				continue;
			}

			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => count( self::picked( $key, '' ) ),
				// Each set opens in an order of its own, so the sort does not go along; and no search goes to Spam.
				'href'    => self::address( $key, self::SPAM === $key ? '' : $find, $size ),
				'current' => $show === $key,
			);
		}

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-mentor-applications-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().

		if ( self::NEEDS !== $show ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		}

		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>' . WPCPM_UI::narrow( array( $field ), $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * How many more a search finds under All, with the way there: a search in one set must not read as a search in all.
	 *
	 * @param string $show The set shown.
	 * @param string $find Words to find.
	 */
	private static function render_elsewhere( string $show, string $find ): void {
		$more = '' === $find || self::ALL === $show ? 0 : count( self::picked( self::ALL, $find ) ) - count( self::picked( $show, $find ) );

		if ( $more < 1 ) {
			return;
		}

		/* translators: %s: how many more mentor applications match a search. "All" is a set's name on the same page. */
		$words = sprintf( _n( '%s more matches under All', '%s more match under All', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) );

		echo WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( self::address( self::ALL, $find ) ) . '">' . esc_html( $words ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
	}

	/**
	 * The table, an application a row, under it the paging line, and over it the bar where applicants can be selected.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param string   $show    The set shown.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 * @param array[]  $whole   The rows of every page, in the order asked.
	 */
	private static function render_list( array $rows, string $show, array $state, array $page, callable $address, array $whole ): void {
		$columns = array(
			'applicant' => array(
				'key'    => 'applicant',
				'label'  => __( 'Applicant', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
				'sorts'  => 'applicant',
			),
			'applied'   => array(
				'key'   => 'applied',
				'label' => __( 'Applied', 'wpcredits-program-manager' ),
				'kind'  => 'date',
				'sorts' => 'applied',
			),
			'where'     => array(
				'key'   => 'where',
				'label' => __( 'Where it is', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			'action'    => array(
				'key'   => 'action',
				'label' => '',
				'kind'  => 'action',
			),
		);

		if ( ! in_array( $show, array( self::NEEDS, self::INFO, self::SECOND, self::ALL, self::MADE ), true ) ) {
			unset( $columns['action'] );
		}

		$columns = WPCPM_List_State::columns( $columns, $state, $address );
		$chosen  = self::carried();
		$mentors = in_array( $show, array( self::ALL, self::MADE ), true ) ? self::mentors() : array();
		// Only the applicants who wait for the course can be selected, so only their own set has the boxes and the bar.
		$all   = self::COURSE === $show ? self::cans( $whole ) : array();
		$cans  = array_intersect_key( $all, array_column( $rows, 'id', 'id' ) );
		$on    = array() === $all ? array() : array_flip( WPCPM_Mentor_Applications_Bulk_View::chosen( array_map( 'strval', array_keys( $cans ) ), array_map( 'strval', array_keys( $all ) ) ) );
		$table = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Mentor applications', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$name  = '<a href="' . esc_url( WPCPM_List_State::address( self::one_url( $row['id'] ), $chosen ) ) . '">' . WPCPM_UI::breakable( $row['name'] ) . '</a>' . WPCPM_UI::cell_sub( $row['reference'] );
			$name .= array() === self::graduate( $row['post'] ) ? '' : WPCPM_UI::cell_sub( _x( 'Graduate', 'an applicant who finished the program as a student', 'wpcredits-program-manager' ) );
			$name  = array() === $all ? $name : WPCPM_UI::pick_cell( WPCPM_Mentor_Applications_Bulk_View::box( (string) $row['id'], $row['name'], $cans[ $row['id'] ] ?? array(), isset( $on[ $row['id'] ] ) ), $name );
			$cells = array(
				'applicant' => $name,
				'applied'   => WPCPM_UI::whole( (string) WPCPM_Dates::day( $row['at'] ) ),
				'where'     => self::where( $row ),
				'action'    => self::action( $row, $mentors, $chosen ),
			);

			$table .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$table .= WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$table .= WPCPM_UI::row_close();
		}

		$table .= WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Mentor applications, pages', 'wpcredits-program-manager' ), $state, $page, $address );
		$rest   = array_diff_key( array_intersect_key( $all, $on ), $cans );
		$bar    = WPCPM_Mentor_Applications_Bulk_View::bar( $cans, count( array_intersect_key( $cans, $on ) ), $rest, $address( WPCPM_List_State::args( $state ) ), count( $all ), (int) $page['pages'] );

		echo WPCPM_Mentor_Applications_Bulk_View::around( $bar, $table ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in WPCPM_Mentor_Applications_Bulk_View.
	}

	/**
	 * What to do about a row: read and decide it, or open the mentor it made.
	 *
	 * @param array    $row     A row of `read()`.
	 * @param string[] $mentors `mentors()`.
	 * @param array    $chosen  `carried()`.
	 * @return string Escaped markup; '' for nothing.
	 */
	private static function action( array $row, array $mentors, array $chosen ): string {
		if ( self::NEEDS === $row['set'] ) {
			$page = WPCPM_List_State::address( self::one_url( $row['id'] ), $chosen );

			return self::approve( $row, $page ) . ' ' . self::review( $row, $page, 'quiet' );
		}

		return self::MADE === $row['set'] ? self::mentor_button( $row, $mentors, 'quiet' ) : '';
	}

	/**
	 * Approve on the list: the application's page with the question open, over the answers it is decided on (1.123.174).
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $page The application's page, not escaped.
	 * @return string Escaped markup; '' for an application with no address to send the link to.
	 */
	private static function approve( array $row, string $page ): string {
		return '' === (string) WPCPM_Mentor_Application::email_of( $row['post'] ) ? '' : WPCPM_UI::button(
			array(
				'label'   => __( 'Approve', 'wpcredits-program-manager' ),
				'kind'    => 'secondary',
				'href'    => WPCPM_List_State::address( $page, array( self::ARG_APPROVE => '1' ) ) . '#' . self::decide_id( $row['id'] ),
				'context' => $row['name'],
				'side'    => 'front',
			)
		);
	}

	/**
	 * The id of an application's decisions, which the page's links lead to.
	 *
	 * @param int $id The application.
	 * @return string
	 */
	private static function decide_id( int $id ): string {
		return 'wpcpm-mentor-application-' . $id;
	}

	/**
	 * The way to an application's page.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $href The page, not escaped.
	 * @param string $kind The button's kind.
	 * @return string Escaped markup.
	 */
	private static function review( array $row, string $href, string $kind ): string {
		return WPCPM_UI::button(
			array(
				'label'   => __( 'Review', 'wpcredits-program-manager' ),
				'kind'    => $kind,
				'href'    => $href,
				'context' => $row['name'],
				'side'    => 'front',
			)
		);
	}

	/**
	 * The way to the mentor an application made.
	 *
	 * @param array    $row     A row of `read()`.
	 * @param string[] $mentors `mentors()`.
	 * @param string   $kind    The button's kind.
	 * @return string Escaped markup; '' for an account that is gone or no mentor's now.
	 */
	private static function mentor_button( array $row, array $mentors, string $kind ): string {
		$user = (int) WPCPM_Mentor_Application::user_of( $row['post'] );

		if ( ! isset( $mentors[ $user ] ) || ! get_userdata( $user ) instanceof WP_User ) {
			return '';
		}

		return WPCPM_UI::button(
			array(
				'label'   => __( 'Open the mentor', 'wpcredits-program-manager' ),
				'kind'    => $kind,
				'href'    => $mentors[ $user ],
				'context' => $row['name'],
				'side'    => 'front',
			)
		);
	}

	/*
	 * The card on Overview
	 * --------------------------------------------------------------------
	 */

	/**
	 * Mentor applications, a queue of Overview's Waiting for you: the ones to decide, the one that waited longest first,
	 * each with the way to its page, since nobody decides one without its answers. Overview draws it only when there is one.
	 *
	 * @param WP_Post[] $posts `needing()`.
	 */
	public static function render_card( array $posts ): void {
		$count = count( $posts );
		$title = __( 'Mentor applications', 'wpcredits-program-manager' );
		$label = __( 'Open Mentor applications', 'wpcredits-program-manager' );
		$lead  = '';

		if ( $count > self::CARD_MAX ) {
			/* translators: %s: how many rows a list has. */
			$label = sprintf( _n( 'Show all %s', 'Show all %s', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );
			/* translators: 1: how many applications the card shows, 2: how many wait in all. */
			$lead = WPCPM_UI::intro( sprintf( _n( 'The %1$s that have waited longest, of %2$s.', 'The %1$s that have waited longest, of %2$s.', $count, 'wpcredits-program-manager' ), number_format_i18n( self::CARD_MAX ), number_format_i18n( $count ) ), 'muted' );
		}

		$screen = array(
			'label'   => $label,
			'href'    => self::list_url(),
			/* translators: %s: the card's title. */
			'context' => sprintf( __( 'for the %s card', 'wpcredits-program-manager' ), $title ),
		);

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'    => self::CARD,
					'title'  => $title,
					'help'   => WPCPM_Guide_Jobs::link( 'mentor-application', $title ),
					'count'  => $count,
					'open'   => $count > 0,
					/* translators: %s: how many things on the card wait for an Administrator's decision. */
					'state'  => sprintf( _n( '%s waiting', '%s waiting', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
					'action' => $screen,
				)
			)
		);

		if ( 0 === $count ) {
			echo WPCPM_UI::list_empty( self::nothing( self::NEEDS ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		} else {
			$list = $lead . WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( array_slice( $posts, 0, self::CARD_MAX ) as $post ) {
				$list .= self::card_row( self::row( $post ) );
			}

			echo $list . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in card_row() and the parts.
		}

		echo WPCPM_UI::fold_foot( $screen['href'], $screen['label'], $screen['context'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_foot().
		WPCPM_Dashboard_Card::close();
	}

	/**
	 * One application on the card: who, since when and how long, what stands in the way, and Review. It stays one row
	 * (1.123.145): it is decided on its own page, so there is nothing to open here.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function card_row( array $row ): string {
		list( $words, $tone ) = self::tag( $row['state'] );
		$page                 = self::one_url( $row['id'] );
		/* translators: %s: the day a mentor application was sent. */
		$facts = array( sprintf( __( 'Applied %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $row['at'] ) ), WPCPM_Dashboard_Card::waited( $row['at'] ) );

		return WPCPM_UI::row(
			array(
				'name_html' => WPCPM_UI::breakable( $row['name'] ),
				'href'      => $page,
				'tag'       => array(
					'words' => $words,
					'tone'  => $tone,
				),
				'facts'     => array_merge( $facts, array_column( self::marks( $row ), 0 ) ),
				'actions'   => array( self::review( $row, $page, 'secondary' ) ),
			)
		);
	}

	/*
	 * One application
	 * --------------------------------------------------------------------
	 */

	/**
	 * One application's own page: where it is, its decisions, every answer, and its history.
	 *
	 * @param array $row   A row of `read()`.
	 * @param array $frame `render()`'s.
	 */
	private static function render_one( array $row, array $frame ): void {
		$chosen  = self::carried();
		$back    = WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $chosen );
		$mentor  = self::MADE === $row['set'] ? self::mentor_button( $row, self::mentors(), 'secondary' ) : '';
		$answers = array();
		/* translators: %s: the day a mentor application was sent. */
		$lede = esc_html( sprintf( __( 'Applied %s.', 'wpcredits-program-manager' ), WPCPM_Dates::day( $row['at'] ) ) ) . ' <a href="' . esc_url( $back ) . '">' . esc_html__( 'Back to the applications', 'wpcredits-program-manager' ) . '</a>';

		self::render_head( (string) $frame['page_name'], WPCPM_UI::breakable( $row['name'] ), $lede );
		self::render_said( $frame );

		echo WPCPM_UI::item_open( 'wpcpm-mentor-application' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		self::render_facts( self::facts( $row ), __( 'Where it is', 'wpcredits-program-manager' ) );

		if ( '' !== $mentor ) {
			echo WPCPM_UI::actions( array( $mentor ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		echo self::stages( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::stages().

		$decide = self::render_decide( $row, $chosen );

		$language = static function () use ( $row, $chosen ): void {
			self::hidden( $row, array( 'action' => WPCPM_Mentor_Application_Queue::ACTION_LANGUAGE ), $chosen );
		};

		foreach ( WPCPM_Mentor_Application_Queue::answers( $row['post'], $language ) as $answer ) {
			$answers[] = array( $answer[0], $answer[1] );
		}

		echo WPCPM_UI::heading( __( 'Answers', 'wpcredits-program-manager' ), 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		self::render_facts( $answers, __( 'Answers', 'wpcredits-program-manager' ) );

		// The decisions stand over the answers, in sight at once; whoever read to the end gets back to them in one press.
		if ( '' !== $decide ) {
			echo WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( '#' . $decide ) . '">' . esc_html__( 'Back to Decide', 'wpcredits-program-manager' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped on this line.
		}

		self::render_history( $row );
		echo '</article>';
	}

	/**
	 * The three steps from an application to an active mentor, and which is the one now: who reads an application sees what
	 * Approve begins, and that the rest comes by itself where the settings have it so.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup; '' for an application that is closed, declined or spam.
	 */
	private static function stages( array $row ): string {
		$at = array(
			self::NEEDS  => 0,
			self::COURSE => 1,
			self::MADE   => 3,
		)[ $row['set'] ] ?? -1;

		// The course shows: what is left is the third step, by the reader's press or once the setting is on again.
		$at     = self::COURSE === $row['set'] && WPCPM_Mentor_Application::course_shows( $row['post'] ) ? 2 : $at;
		$makes  = __( 'You press Make active mentor. The site makes their account and emails the invitation.', 'wpcredits-program-manager' );
		$looks  = (bool) WPCPM_Settings::get_value( 'checker_cron_enabled', false );
		$stages = array(
			array(
				'title' => __( 'You approve', 'wpcredits-program-manager' ),
				'says'  => __( 'They get an email with the link to the mentors\' course.', 'wpcredits-program-manager' ),
				'done'  => WPCPM_Mentor_Application::last_at( $row['id'], WPCPM_Mentor_Application::EVENT_SELECTED ),
			),
			array(
				'title' => __( 'They complete the course', 'wpcredits-program-manager' ),
				'says'  => $looks ? __( 'The site looks for it on their WordPress.org profile every day.', 'wpcredits-program-manager' ) : __( 'The site does not look for it by itself now.', 'wpcredits-program-manager' ),
				'done'  => 0,
			),
			array(
				'title' => __( 'Active mentor', 'wpcredits-program-manager' ),
				'says'  => $at < 2 && self::makes_by_itself() ? __( 'The site makes their account and emails the invitation.', 'wpcredits-program-manager' ) : $makes,
				'done'  => self::MADE === $row['set'] ? WPCPM_Mentor_Application_Queue::activated_time( $row['post'] ) : 0,
			),
		);

		if ( ! WPCPM_Mentor_Activation::enabled() ) {
			$stages[2]['says'] = __( 'Waits: Make mentors from applications is off in Settings.', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::stages_at( $at, $stages );
	}

	/**
	 * Whether the daily check makes a mentor of an applicant whose course shows, with no press.
	 *
	 * @return bool
	 */
	private static function makes_by_itself(): bool {
		return WPCPM_Mentor_Activation::enabled() && WPCPM_Settings::get_value( 'checker_cron_enabled', false ) && WPCPM_Settings::get_value( 'checker_cron_promotes', false );
	}

	/**
	 * Whether all that is left of an application is the press that makes a mentor: approved, and the course shows.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_ready( array $row ): bool {
		return self::COURSE === $row['set'] && WPCPM_Mentor_Activation::enabled() && WPCPM_Mentor_Application::course_shows( $row['post'] );
	}

	/**
	 * What is known of an application beside its answers.
	 *
	 * @param array $row A row of `read()`.
	 * @return array[] Each a label and its value as escaped markup.
	 */
	private static function facts( array $row ): array {
		$post  = $row['post'];
		$where = array( self::since( $row ) );

		if ( WPCPM_Mentor_Application::STATE_HELD === $row['state'] ) {
			$where = array_column( array_filter( WPCPM_Mentor_Application_Queue::marks( $post, $row['state'] ), array( self::class, 'is_held' ) ), 2 );
		}

		$facts = array( array( __( 'Where it is', 'wpcredits-program-manager' ), WPCPM_UI::tag( ...self::tag( $row['state'] ) ) . implode( '', array_map( array( 'WPCPM_UI', 'cell_sub' ), array_values( array_filter( $where ) ) ) ) ) );

		foreach ( self::marks( $row ) as $mark ) {
			$facts[] = array( $mark[0], esc_html( $mark[1] ) );
		}

		if ( self::COURSE === $row['set'] ) {
			$facts[] = array( __( 'Course', 'wpcredits-program-manager' ), implode( '<br />', array_map( 'esc_html', WPCPM_Mentor_Application_Queue::course_lines( $post ) ) ) );
		}

		if ( self::MADE === $row['set'] ) {
			$user    = get_userdata( (int) WPCPM_Mentor_Application::user_of( $post ) );
			$link    = $user instanceof WP_User ? (string) get_edit_user_link( (int) $user->ID ) : '';
			$login   = $user instanceof WP_User ? WPCPM_UI::breakable( (string) $user->user_login ) : esc_html__( 'The account made for this mentor no longer exists.', 'wpcredits-program-manager' );
			$facts[] = array( __( 'Account', 'wpcredits-program-manager' ), '' === $link ? $login : '<a href="' . esc_url( $link ) . '">' . $login . '</a>' );

			foreach ( array(
				__( 'Invitation', 'wpcredits-program-manager' ) => $user instanceof WP_User ? WPCPM_Mentor_Application_Queue::invitation_line( $post ) : '',
				__( 'Record', 'wpcredits-program-manager' )     => WPCPM_Mentor_Application_Queue::airtable_line( $post ),
			) as $label => $line ) {
				if ( '' !== $line ) {
					$facts[] = array( $label, esc_html( $line ) );
				}
			}
		}

		$graduate = self::graduate( $post );

		if ( array() !== $graduate ) {
			$facts[] = array( __( 'Graduate of the program', 'wpcredits-program-manager' ), self::graduated( $graduate ) );
		}

		$facts[] = array( __( 'Reference', 'wpcredits-program-manager' ), esc_html( $row['reference'] ) );

		return $facts;
	}

	/**
	 * What an application's page says of a graduate: their track, the day they graduated, and the way to their page.
	 *
	 * @param array $graduate What `graduate()` found.
	 * @return string Escaped markup.
	 */
	private static function graduated( array $graduate ): string {
		$record = WPCPM_Enrollments::get( (int) $graduate['post_id'] );
		$day    = is_array( $record['graduation'] ?? null ) ? WPCPM_Dates::day( $record['graduation']['date'] ?? '' ) : '';
		$page   = add_query_arg( WPCPM_Administrators_Dashboard::ARG_ENROLLMENT, rawurlencode( (string) $graduate['key'] ), WPCPM_Administrators_Dashboard::view_url( 'students' ) );
		$track  = WPCPM_Enrollment_Card::track_name( (string) ( $graduate['track'] ?? '' ) );
		/* translators: %s: a date. */
		$when = '' === $day ? '' : sprintf( __( 'Graduated on %s', 'wpcredits-program-manager' ), $day );

		return esc_html( $track ) . ( '' === $when ? '' : WPCPM_UI::cell_sub( $when ) )
			. WPCPM_UI::cell_sub( '', '<a href="' . esc_url( $page ) . '">' . esc_html__( 'Open the student', 'wpcredits-program-manager' ) . '</a>' );
	}

	/**
	 * Whether a mark of the queue is the one that says why an application is held.
	 *
	 * @param array $mark One of `WPCPM_Mentor_Application_Queue::marks()`.
	 * @return bool
	 */
	private static function is_held( array $mark ): bool {
		return 'held' === $mark[0];
	}

	/**
	 * A key and value table.
	 *
	 * @param array[] $rows    Each a label and its value as escaped markup, null for no answer.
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
			$out .= null === $row[1] ? WPCPM_UI::cell( $value, esc_html__( 'No answer', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $value, $row[1] );
			$out .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in the parts.
	}

	/**
	 * An application's history, the newest line first: what happened, when, who did it, and the note they wrote.
	 *
	 * @param array $row A row of `read()`.
	 */
	private static function render_history( array $row ): void {
		$out = WPCPM_UI::heading( __( 'History', 'wpcredits-program-manager' ), 'h2' ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( array_reverse( WPCPM_Mentor_Application_Queue::history( $row['post'] ) ) as $one ) {
			$out .= WPCPM_UI::row(
				array(
					'name'  => self::capital( $one['what'] ),
					'facts' => array(
						array( 'html' => '<time datetime="' . esc_attr( gmdate( 'c', $one['at'] ) ) . '">' . WPCPM_UI::whole( (string) WPCPM_Dates::moment( $one['at'] ) ) . '</time>' ),
						self::capital( $one['who'] ),
					),
					'more'  => '' === $one['note'] ? '' : WPCPM_UI::note( $one['note'] ),
				)
			);
		}

		echo $out . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Words that stand alone, with a capital first.
	 *
	 * @param string $words The words.
	 * @return string
	 */
	private static function capital( string $words ): string {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $words, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $words, 1, null, 'UTF-8' ) : ucfirst( $words );
	}

	/*
	 * The decisions
	 * --------------------------------------------------------------------
	 */

	/**
	 * Print the decisions an application's state allows, each its own form, and what they do.
	 *
	 * Ask for more information and Decline are not offered while the address is not confirmed: the press would be refused,
	 * and the page says what to do instead. Approve is, with the warning that the email goes to that address (1.123.174).
	 *
	 * @param array $row    A row of `read()`.
	 * @param array $chosen `carried()`.
	 * @return string The id of what was drawn, '' for no decision.
	 */
	private static function render_decide( array $row, array $chosen ): string {
		$id        = '';
		$offered   = array_diff_key( WPCPM_Mentor_Application_Queue::offered( $row['post'], $row['state'] ), array( 'airtable' => 1 ) );
		$offered   = self::reachable( $row ) ? $offered : array_diff_key( $offered, array_flip( '' === (string) WPCPM_Mentor_Application::email_of( $row['post'] ) ? array( 'select', 'info', 'decline' ) : array( 'info', 'decline' ) ) );
		$asks      = '' !== self::asked( self::ARG_APPROVE );
		$decisions = array();

		foreach ( $offered as $key => $one ) {
			$panel       = self::panel( (string) $key, $row );
			$takes_note  = array() !== $panel;
			$problem     = (string) ( $one['refused'] ?? '' );
			$kept        = $one['kept'] ?? null;
			$decisions[] = array(
				'key'           => (string) $key,
				'label'         => (string) $one['label'],
				'kind'          => array(
					'select'   => 'primary',
					'complete' => 'primary',
					'decline'  => 'danger',
					'spam'     => 'danger',
					'withdraw' => 'danger',
				)[ $key ] ?? 'secondary',
				// The panel says what the press does, so only one that acts at once asks.
				'confirm'       => $takes_note ? '' : (string) ( $one['confirm'] ?? '' ),
				'confirm_label' => $panel['button'] ?? '',
				'fields'        => $takes_note ? WPCPM_UI::intro( $panel['says'] ) . self::note_field( (string) $key, $row['id'], ! empty( $one['needed'] ), is_string( $kept ) ? $kept : '', $problem ) : '',
				'open'          => is_string( $kept ) || '' !== $problem || ( $asks && 'select' === $key ),
				'form_attrs'    => array(
					'method'          => 'post',
					'action'          => admin_url( 'admin-post.php' ),
					'data-wpcpm-once' => true,
					'data-wpcpm-busy' => __( 'Working', 'wpcredits-program-manager' ),
				),
				'hidden'        => static function () use ( $row, $one, $chosen ): void {
					self::hidden( $row, $one, $chosen );
				},
			);
		}

		$says = self::hint( $row );

		if ( array() !== $decisions ) {
			$id    = self::decide_id( $row['id'] );
			$drawn = WPCPM_UI::decide(
				array(
					'id'        => $id,
					'level'     => 'h2',
					'side'      => 'front',
					'context'   => $row['name'],
					'says'      => $says,
					'waits'     => self::NEEDS === $row['set'] || self::is_ready( $row ),
					'decisions' => $decisions,
				)
			);

			echo $drawn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide().
		} elseif ( '' !== $says ) {
			echo WPCPM_UI::intro( $says, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		return $id;
	}

	/**
	 * What a decision that takes a note says in its panel, and the words on the panel's button.
	 *
	 * @param string $key The decision.
	 * @param array  $row A row of `read()`.
	 * @return array{says: string, button: string}|array{} Empty for a decision that takes no note.
	 */
	private static function panel( string $key, array $row ): array {
		$panels = array(
			'select'   => array(
				'says'   => ( self::reachable( $row ) ? '' : WPCPM_Mentor_Application_Queue::unconfirmed_warning( $row['post'] ) . ' ' ) . __( 'The applicant gets an email with the link to the mentors\' course. The application then waits under Course pending.', 'wpcredits-program-manager' ),
				'button' => __( 'Approve and send the email', 'wpcredits-program-manager' ),
			),
			'info'     => array(
				'says'   => __( 'The applicant gets the email that asks for more information. Your note is not in it.', 'wpcredits-program-manager' ),
				'button' => __( 'Send the request', 'wpcredits-program-manager' ),
			),
			'second'   => array(
				'says'   => __( 'The application stays under Needs you, with your note for a colleague. Nothing is sent to the applicant.', 'wpcredits-program-manager' ),
				'button' => __( 'Ask for a second opinion', 'wpcredits-program-manager' ),
			),
			'decline'  => array(
				'says'   => __( 'The applicant gets the decline email. Your note is not in it.', 'wpcredits-program-manager' ),
				'button' => __( 'Decline and send the email', 'wpcredits-program-manager' ),
			),
			'complete' => array(
				'says'   => WPCPM_Mentor_Applications_Bulk_View::makes(),
				/* translators: %s: the applicant's name. */
				'button' => sprintf( __( 'Make %s a mentor', 'wpcredits-program-manager' ), $row['name'] ),
			),
			'withdraw' => array(
				'says'   => __( 'For an applicant who wrote that they are not going on. The application moves to Closed, and nothing is sent.', 'wpcredits-program-manager' ),
				'button' => __( 'Withdraw the application', 'wpcredits-program-manager' ),
			),
		);

		return $panels[ $key ] ?? array();
	}

	/**
	 * The note a decision takes.
	 *
	 * @param string $key     The decision.
	 * @param int    $id      The application.
	 * @param bool   $needed  Whether the decision needs one.
	 * @param string $kept    What a refused press kept of the typing.
	 * @param string $problem Why it was refused, '' for none.
	 * @return string Escaped markup.
	 */
	private static function note_field( string $key, int $id, bool $needed, string $kept, string $problem ): string {
		$hints = array(
			'second'   => __( 'What a colleague should look at.', 'wpcredits-program-manager' ),
			'withdraw' => __( 'What the applicant wrote.', 'wpcredits-program-manager' ),
			'complete' => __( 'How you know that the course is completed.', 'wpcredits-program-manager' ),
		);

		return WPCPM_UI::field(
			array(
				'type'    => 'textarea',
				'id'      => 'wpcpm-mentor-application-note-' . $key . '-' . $id,
				'name'    => WPCPM_Mentor_Application_Queue::FIELD_NOTE,
				'label'   => __( 'Note', 'wpcredits-program-manager' ),
				'need'    => $needed ? 'required' : 'optional',
				'hint'    => ( isset( $hints[ $key ] ) ? $hints[ $key ] . ' ' : '' ) . __( 'Kept in the history for other Administrators, and never sent.', 'wpcredits-program-manager' ),
				'rows'    => 3,
				'value'   => $kept,
				'problem' => $problem,
				'attrs'   => array_filter(
					array(
						'minlength' => $needed ? WPCPM_Mentor_Application_Queue::MIN_NOTE : 0,
						'maxlength' => (int) WPCPM_Typed_Text::drawn_limit( '', WPCPM_Mentor_Application_Queue::MAX_NOTE ),
					)
				),
			)
		);
	}

	/**
	 * Print what a press sends: its own nonce, which application, the state it was drawn in, and the way back to this
	 * page over the list as it stood.
	 *
	 * @param array $row    A row of `read()`.
	 * @param array $one    One of `WPCPM_Mentor_Application_Queue::offered()`.
	 * @param array $chosen `carried()`.
	 */
	private static function hidden( array $row, array $one, array $chosen ): void {
		$show = (string) $chosen[ self::ARG_SHOW ];
		unset( $chosen[ self::ARG_SHOW ] );

		echo WPCPM_UI::nonce( $one['action'] . '_' . $row['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $one['action'] ) );
		printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( WPCPM_Mentor_Application_Queue::FIELD_APPLICATION ), (int) $row['id'] );

		if ( '' !== (string) ( $one['drawn'] ?? '' ) ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Mentor_Application_Queue::FIELD_DRAWN ), esc_attr( (string) $one['drawn'] ) );
		}

		WPCPM_Return::view_field( self::VIEW, '', $show, $chosen + array( self::ARG_ONE => (string) $row['id'] ) );
	}

	/**
	 * What the decisions do, in a line over them, or what happens with none.
	 *
	 * @param array $row A row of `read()`.
	 * @return string '' for nothing to say.
	 */
	private static function hint( array $row ): string {
		switch ( $row['set'] ) {
			case self::NEEDS:
				return self::reachable( $row )
					? __( 'Approve, Ask for more information and Decline email the applicant. Second opinion and Mark as spam send nothing. The site asks you to confirm each one first.', 'wpcredits-program-manager' )
					: self::unconfirmed_hint( $row );
			case self::COURSE:
				if ( self::is_ready( $row ) ) {
					return __( 'The course shows on the applicant\'s WordPress.org profile. Press Make active mentor.', 'wpcredits-program-manager' );
				}

				if ( ! WPCPM_Mentor_Activation::enabled() ) {
					return '';
				}

				if ( self::makes_by_itself() ) {
					return __( 'The site looks for the course on the applicant\'s WordPress.org profile every day, and makes them a mentor when it shows. Press Make active mentor if you know already that they completed it.', 'wpcredits-program-manager' );
				}

				return WPCPM_Settings::get_value( 'checker_cron_enabled', false )
					? __( 'The site looks for the course on the applicant\'s WordPress.org profile every day. Press Make active mentor once it shows, or sooner if you know already that they completed it.', 'wpcredits-program-manager' )
					: __( 'The site does not look for the course by itself now. Press Make active mentor once you know that the applicant completed it.', 'wpcredits-program-manager' );
			case self::LAPSED:
			case self::DECLINED:
				$again = __( 'Approve takes the application up again: the applicant gets an email with the link to the mentors\' course.', 'wpcredits-program-manager' );

				if ( self::reachable( $row ) ) {
					return $again;
				}

				return '' === (string) WPCPM_Mentor_Application::email_of( $row['post'] ) ? self::unconfirmed_hint( $row ) : $again . ' ' . self::unconfirmed_hint( $row );
			case self::SPAM:
				return __( 'Put back in the queue returns the application to Needs you. An applicant who never had the confirmation link gets it then.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * What the decisions do for somebody whose address is not confirmed: when to approve them, and when to wait.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function unconfirmed_hint( array $row ): string {
		$open = self::NEEDS === $row['set'];

		if ( '' === (string) WPCPM_Mentor_Application::email_of( $row['post'] ) ) {
			$none = __( 'This application holds no email address, so it cannot be approved.', 'wpcredits-program-manager' );

			return $open ? $none . ' ' . __( 'Second opinion and Mark as spam send nothing. The site asks you to confirm each one first.', 'wpcredits-program-manager' ) : $none;
		}

		$warning = WPCPM_Mentor_Application_Queue::unconfirmed_warning( $row['post'] );

		return $open ? $warning . ' ' . __( 'If you do not, send them the link and wait. Second opinion and Mark as spam send nothing.', 'wpcredits-program-manager' ) : $warning;
	}
}
