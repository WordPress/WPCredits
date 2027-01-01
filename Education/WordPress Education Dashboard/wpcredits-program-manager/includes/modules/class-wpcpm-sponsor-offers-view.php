<?php
/**
 * Administrator Dashboard - the Offers and codes view (1.123.143).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every offer of a sponsor, at `?wpcpm_view=sponsor-offers`, and for each offer two pages, what it is and who claimed a code:
 * what the wp-admin Sponsors screen's Offers and codes tab held. A sponsor sees numbers alone; the names are here, for
 * Administrators.
 *
 * - What can be claimed today is first, and every other state is a press away with its count.
 * - The search also finds a person who claimed, by name or address, a voided claim among them: a person who writes in about a
 *   code gets the offer, the day and what became of it in one look.
 * - A code is never drawn whole: its last four characters tell one from another.
 * - Void and Create the first offer are the Sponsors module's own handlers, with their nonces and questions
 *   (`WPCPM_Sponsors::handle_claim_void()`, `handle_seed()`); only the way back is this view's.
 */
final class WPCPM_Sponsor_Offers_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'sponsor-offers';

	/** The list's address arguments start with it. */
	const PREFIX = 'wpcpm_sponsor_offers';

	/** The state shown. */
	const ARG_SHOW = 'wpcpm_sponsor_offers_show';

	/** Words to find in the company, the offer or the person who claimed. */
	const ARG_FIND = 'wpcpm_sponsor_offers_find';

	/** The one company whose offers are shown, by its key. */
	const ARG_COMPANY = 'wpcpm_sponsor_offers_company';

	/** The one offer shown, by its ID. */
	const ARG_ONE = 'wpcpm_sponsor_offers_one';

	/** Which of an offer's pages: none for the offer itself, PART_CLAIMS for who claimed. */
	const ARG_PART = 'wpcpm_sponsor_offers_part';

	/** The page of who claimed. The email about a code that did not work opens it (`WPCPM_Admin_Redirects`). */
	const PART_CLAIMS = 'claims';

	/** The claims on an offer's page have a sort and pages of their own, with these arguments. */
	const PREFIX_CLAIMS = 'wpcpm_sponsor_offers_claims';

	/** The set the view opens with: what a person can claim today. */
	const LIVE = 'live';

	/** The offers that wait for an Administrator: new ones, and live or paused ones with a change to approve. */
	const WAITING = 'review';

	/** Every offer. */
	const ALL = 'all';

	/** The approved companies that have an account and no offer, at the page's foot. */
	const ANCHOR_NONE = 'wpcpm-sponsor-offers-none';

	/** How many people who match a search a row names; the offer's page has them all. */
	const NAMED = 3;

	/** A code this short would be whole when its last four characters are drawn, so nothing of it is. */
	const ENDING = 4;

	/** A text of more characters than this takes a line of its own among the facts: in a column it would be a tall one. */
	const LONG = 120;

	/**
	 * Every offer by its ID, read once a drawing.
	 *
	 * @var array[]|null
	 */
	private static $rows = null;

	/**
	 * Whether the view is the page's: with the Sponsors view, whose companies the offers belong to.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return WPCPM_Sponsors_View::shown();
	}

	/**
	 * A page of one offer.
	 *
	 * @param int    $id   The offer's post ID.
	 * @param string $part PART_CLAIMS for who claimed; '' for the offer itself.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function url( int $id, string $part = '' ): string {
		if ( '' === (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		return (string) add_query_arg( array( self::ARG_ONE => $id ) + ( self::PART_CLAIMS === $part ? array( self::ARG_PART => $part ) : array() ), WPCPM_Administrators_Dashboard::view_url( self::VIEW ) );
	}

	/**
	 * Draw the view: one offer's page when the address names one, else the list.
	 *
	 * @param array $frame `page_name` and `messages`, as `WPCPM_Administrators_Dashboard::people_frame()` gives them.
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			return;
		}

		self::$rows = null;

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);
		$asked = self::asked( self::ARG_ONE );
		$one   = 1 === preg_match( '/^[1-9][0-9]{0,18}\z/', $asked ) ? ( self::read()[ (int) $asked ] ?? null ) : null;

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
	 * @param bool  $gone  Whether the address asks for an offer the site does not hold.
	 */
	private static function render_all( array $frame, bool $gone ): void {
		$show    = self::show();
		$find    = self::asked( self::ARG_FIND );
		$company = self::company();
		$state   = self::list_state();
		$rows    = self::ordered( self::picked( $show, $find, $company ), $state );
		$page    = WPCPM_List_State::slice( $rows, $state );
		$without = self::without_offer();
		$link    = static function ( array $list_args ) use ( $show, $find, $company ): string {
			return self::address( $show, $find, $company, $list_args );
		};

		self::render_head( (string) $frame['page_name'], esc_html__( 'Offers and codes', 'wpcredits-program-manager' ), self::lede( count( $without ) ) );
		self::render_said( $frame, $gone );
		self::render_bar( $show, $find, $company, $state );

		if ( array() === $rows ) {
			self::render_nothing( $show, $find, $company );
		} else {
			self::render_elsewhere( $show, $find, $company );

			$count = count( $rows );
			/* translators: %s: how many offers a list holds. */
			$words = sprintf( _n( '%s offer', '%s offers', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );

			echo WPCPM_UI::list_head( $words, '', self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().
			self::render_list( $page['rows'], $find, $state, $page, $link );
		}

		self::render_without( $without );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every offer, the oldest first.
	 *
	 * @return array[] By ID: `id`, `offer` (as `WPCPM_Sponsor_Offers::read()` gives it), `company` (its name, or its key while
	 *                 the site holds no company of that key), `test`, `set` (the state it is shown under) and `waits`.
	 */
	private static function read(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}

		self::$rows = array();

		foreach ( WPCPM_Sponsor_Offers::all() as $offer ) {
			$row  = WPCPM_Sponsors_Index::row( $offer['sponsor'] );
			$name = is_array( $row ) ? trim( (string) $row['name'] ) : '';

			self::$rows[ (int) $offer['id'] ] = array(
				'id'      => (int) $offer['id'],
				'offer'   => $offer,
				'title'   => '' !== trim( (string) $offer['title'] ) ? trim( (string) $offer['title'] ) : __( '(no title)', 'wpcredits-program-manager' ),
				'company' => '' !== $name ? $name : (string) $offer['sponsor'],
				'test'    => is_array( $row ) && WPCPM_Sponsors_Index::is_test( $row ),
				// Nobody can claim one past its last day, so it is with the ended ones, as on the Sponsor Dashboard.
				'set'     => WPCPM_Sponsor_Offers::is_past( $offer ) ? WPCPM_Sponsor_Offers::STATE_ENDED : (string) $offer['state'],
				'waits'   => WPCPM_Sponsor_Offers::is_waiting( $offer ),
			);
		}

		return self::$rows;
	}

	/**
	 * Whether everyone uses the one code of an offer.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_shared( array $row ): bool {
		return WPCPM_Sponsor_Offers::KIND_SHARED === $row['offer']['kind'];
	}

	/**
	 * How many claims an offer has now, the voided ones left out.
	 *
	 * @param array $row A row of `read()`.
	 * @return int
	 */
	private static function claimed( array $row ): int {
		if ( ! self::is_shared( $row ) ) {
			return (int) WPCPM_Sponsor_Codes::counts( $row['id'] )['claimed'];
		}

		return count(
			array_filter(
				WPCPM_Sponsor_Codes::claims( $row['id'] ),
				static function ( array $claim ): bool {
					return empty( $claim['v'] );
				}
			)
		);
	}

	/**
	 * Who claimed from an offer, the voided claims among them, the last one first.
	 *
	 * @param array $row A row of `read()`.
	 * @return array[] Each `user`, `name`, `email`, `at`, `voided` (when it was voided, or 0) and `index` (which code).
	 */
	private static function claims( array $row ): array {
		$out = array();

		foreach ( WPCPM_Sponsor_Codes::claims( $row['id'] ) as $claim ) {
			$user = get_userdata( (int) $claim['u'] );
			$name = $user instanceof WP_User ? trim( (string) $user->display_name ) : '';

			if ( '' === $name ) {
				/* translators: %d: the number of an account that was deleted. */
				$name = $user instanceof WP_User ? (string) $user->user_login : sprintf( __( 'Account %d, no longer on the site', 'wpcredits-program-manager' ), (int) $claim['u'] );
			}

			$out[] = array(
				'user'   => (int) $claim['u'],
				'name'   => $name,
				'email'  => $user instanceof WP_User ? (string) $user->user_email : '',
				'at'     => (int) $claim['at'],
				'voided' => (int) ( $claim['v'] ?? 0 ),
				'index'  => (int) $claim['i'],
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['at'] <=> $a['at'];
			}
		);

		return $out;
	}

	/**
	 * How the code of a claim ends. Read for the claims a page draws alone: each code is opened from its sealed copy.
	 *
	 * @param array $row   A row of `read()`.
	 * @param int   $index The code's place in the pool, as `claims()` gives it.
	 * @return string Its last four characters; '' for a code so short that they would be the whole of it.
	 */
	private static function ending( array $row, int $index ): string {
		$code = WPCPM_Sponsor_Codes::SHARED_INDEX === $index ? (string) WPCPM_Sponsor_Codes::shared( $row['id'] ) : (string) WPCPM_Sponsor_Codes::code_at( $row['id'], $index );

		return mb_strlen( $code ) > self::ENDING ? mb_substr( $code, -self::ENDING ) : '';
	}

	/**
	 * How a code ends, as a table says it.
	 *
	 * @param string $ending `ending()`.
	 * @return string Escaped markup.
	 */
	private static function ending_words( string $ending ): string {
		return '' !== $ending ? '<code>' . esc_html( $ending ) . '</code>' : esc_html__( 'Too short to show', 'wpcredits-program-manager' );
	}

	/**
	 * Read the pools of some offers in one query, and with them the accounts of whoever claimed, in place of one query for
	 * each.
	 *
	 * @param array[] $rows   Rows of `read()`.
	 * @param bool    $people Whether the accounts are needed too.
	 */
	private static function prime( array $rows, bool $people = false ): void {
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array_map( array( 'WPCPM_Sponsor_Codes', 'option_name' ), array_column( $rows, 'id' ) ) );
		}

		if ( ! $people ) {
			return;
		}

		$users = array();

		foreach ( $rows as $row ) {
			$users += array_flip( array_map( 'intval', array_column( WPCPM_Sponsor_Codes::claims( $row['id'] ), 'u' ) ) );
		}

		cache_users( array_keys( $users ) );
	}

	/**
	 * Of some claims, those of a person whose name or address holds the words.
	 *
	 * @param array[] $claims `claims()`.
	 * @param string  $find   Words to find.
	 * @return array[]
	 */
	private static function of_person( array $claims, string $find ): array {
		$words = self::fold( $find );

		return '' === $words ? array() : array_values(
			array_filter(
				$claims,
				static function ( array $claim ) use ( $words ): bool {
					return false !== strpos( self::fold( $claim['name'] ), $words ) || false !== strpos( self::fold( $claim['email'] ), $words );
				}
			)
		);
	}

	/**
	 * The approved companies that have an account and no offer, by name.
	 *
	 * @return string[] Key => name.
	 */
	private static function without_offer(): array {
		$have = array();
		$out  = array();

		foreach ( self::read() as $row ) {
			$have[ $row['offer']['sponsor'] ] = true;
		}

		foreach ( WPCPM_Sponsor_Members::live_accounts() as $account ) {
			$key = WPCPM_Sponsor_Members::sponsor_of( $account );
			$row = '' === $key || isset( $have[ $key ] ) ? null : WPCPM_Sponsors_Index::row( $key );

			if ( is_array( $row ) && WPCPM_Sponsors_Index::STATUS_APPROVED === $row['status'] ) {
				$out[ $key ] = '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $key;
			}
		}

		uasort( $out, array( self::class, 'by_name' ) );

		return $out;
	}

	/**
	 * Two names in the order of the alphabet, whatever their accents and capitals.
	 *
	 * @param string $a One.
	 * @param string $b The other.
	 * @return int
	 */
	private static function by_name( string $a, string $b ): int {
		return strcmp( self::fold( $a ), self::fold( $b ) );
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
	 * The sets, in the filter's order, each with its name. Dormant, a state nothing gives an offer now, is named only while
	 * an offer has it.
	 *
	 * @return string[]
	 */
	private static function sets(): array {
		$sets = array(
			self::LIVE                         => WPCPM_Sponsor_Offers::state_label( WPCPM_Sponsor_Offers::STATE_LIVE ),
			WPCPM_Sponsor_Offers::STATE_DRAFT  => self::draft_word(),
			self::WAITING                      => WPCPM_Sponsor_Offers::state_label( WPCPM_Sponsor_Offers::STATE_REVIEW ),
			WPCPM_Sponsor_Offers::STATE_PAUSED => WPCPM_Sponsor_Offers::state_label( WPCPM_Sponsor_Offers::STATE_PAUSED ),
			WPCPM_Sponsor_Offers::STATE_ENDED  => WPCPM_Sponsor_Offers::state_label( WPCPM_Sponsor_Offers::STATE_ENDED ),
		);

		if ( in_array( WPCPM_Sponsor_Offers::STATE_DORMANT, array_column( self::read(), 'set' ), true ) ) {
			$sets[ WPCPM_Sponsor_Offers::STATE_DORMANT ] = WPCPM_Sponsor_Offers::state_label( WPCPM_Sponsor_Offers::STATE_DORMANT );
		}

		return $sets + array( self::ALL => __( 'All', 'wpcredits-program-manager' ) );
	}

	/**
	 * What a draft is called here. A sponsor reads "Not switched on yet", which tells what to press; an Administrator
	 * presses nothing on it.
	 *
	 * @return string
	 */
	private static function draft_word(): string {
		return __( 'Draft', 'wpcredits-program-manager' );
	}

	/**
	 * The set shown.
	 *
	 * @return string
	 */
	private static function show(): string {
		$asked = self::asked( self::ARG_SHOW );

		return isset( self::sets()[ $asked ] ) ? $asked : self::LIVE;
	}

	/**
	 * The company chosen, by its key, whose capitals count.
	 *
	 * @return string '' for every one.
	 */
	private static function company(): string {
		$asked = self::asked( self::ARG_COMPANY );

		return WPCPM_Sponsors_Index::is_key( $asked ) ? $asked : '';
	}

	/**
	 * An argument of the address, a view to read, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A view to read, which changes nothing; cleaned on the next line.
		$value = isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? (string) wp_unslash( $_GET[ $name ] ) : '';

		return trim( sanitize_text_field( $value ) );
	}

	/**
	 * What the list sorts by, each with its heading and what it holds.
	 *
	 * @return array[] A sort's key => the column's name, then 'text', 'number' or 'date'.
	 */
	private static function sorts(): array {
		return array(
			'company' => array( __( 'Company', 'wpcredits-program-manager' ), 'text' ),
			'offer'   => array( __( 'Offer', 'wpcredits-program-manager' ), 'text' ),
			'left'    => array( __( 'Codes left', 'wpcredits-program-manager' ), 'number' ),
			'claimed' => array( __( 'Claimed', 'wpcredits-program-manager' ), 'number' ),
			'void'    => array( __( 'Void', 'wpcredits-program-manager' ), 'number' ),
			'last'    => array( __( 'Last day', 'wpcredits-program-manager' ), 'date' ),
		);
	}

	/**
	 * What the list is sorted by, its page and its rows a page.
	 *
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state(): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts() ), 'company', 'asc', null, get_current_user_id() );
	}

	/**
	 * The address of the list with a reader's choices: the set (left out when it is the first), the search, the company, then
	 * the sort, the page and the rows.
	 *
	 * @param string $show      The set shown.
	 * @param string $find      Words to find.
	 * @param string $company   A company's key.
	 * @param array  $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, string $company, array $list_args = array() ): string {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), self::choices( $show, $find, $company ) + $list_args );
	}

	/**
	 * The three choices as an address holds them.
	 *
	 * @param string $show    The set shown.
	 * @param string $find    Words to find.
	 * @param string $company A company's key.
	 * @return string[]
	 */
	private static function choices( string $show, string $find, string $company ): array {
		return array(
			self::ARG_SHOW    => self::LIVE === $show ? '' : $show,
			self::ARG_FIND    => $find,
			self::ARG_COMPANY => $company,
		);
	}

	/**
	 * What the list is narrowed to, sorted by and its page, as its address holds them: an offer's page and each press carry
	 * them, so the way back is to the list as it stood.
	 *
	 * @return array<string, string|int>
	 */
	private static function carried(): array {
		return self::choices( self::show(), self::asked( self::ARG_FIND ), self::company() ) + WPCPM_List_State::args( self::list_state() );
	}

	/**
	 * A set's offers that match the search and the company.
	 *
	 * @param string $show    The set.
	 * @param string $find    Words to find, '' for every one.
	 * @param string $company A company's key, '' for every one.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find, string $company ): array {
		$words = self::fold( $find );

		if ( '' !== $words ) {
			self::prime( self::read(), true );
		}

		return array_values(
			array_filter(
				self::read(),
				static function ( array $row ) use ( $show, $words, $company ): bool {
					$in = self::ALL === $show || $show === $row['set'] || ( self::WAITING === $show && $row['waits'] );

					if ( ! $in || ( '' !== $company && $company !== $row['offer']['sponsor'] ) ) {
						return false;
					}

					return '' === $words
						|| false !== strpos( self::fold( $row['title'] ), $words )
						|| false !== strpos( self::fold( $row['company'] ), $words )
						|| array() !== self::of_person( self::claims( $row ), $words );
				}
			)
		);
	}

	/**
	 * The rows in the order asked; those that are equal by company, then by offer.
	 *
	 * @param array[] $picked `picked()`.
	 * @param array   $state  `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $picked, array $state ): array {
		usort(
			$picked,
			static function ( array $a, array $b ): int {
				$by = self::by_name( $a['company'], $b['company'] );

				return 0 !== $by ? $by : self::by_name( $a['title'], $b['title'] );
			}
		);

		if ( in_array( $state['sort'], array( 'left', 'claimed', 'void' ), true ) ) {
			self::prime( $picked );
		}

		return WPCPM_List_State::order(
			$picked,
			$state,
			array(
				'company' => static function ( array $row ) {
					return self::fold( $row['company'] );
				},
				'offer'   => static function ( array $row ) {
					return self::fold( $row['title'] );
				},
				'left'    => static function ( array $row ) {
					return self::is_shared( $row ) ? null : (int) WPCPM_Sponsor_Codes::counts( $row['id'] )['available'];
				},
				'claimed' => static function ( array $row ) {
					return self::claimed( $row );
				},
				'void'    => static function ( array $row ) {
					return self::is_shared( $row ) ? null : (int) WPCPM_Sponsor_Codes::counts( $row['id'] )['void'];
				},
				'last'    => static function ( array $row ) {
					return '' !== (string) $row['offer']['expires'] ? (string) $row['offer']['expires'] : null;
				},
			)
		);
	}

	/*
	 * Words
	 * --------------------------------------------------------------------
	 */

	/**
	 * The line under the title: what is live, then what the reader can do, each with its way.
	 *
	 * @param int $without How many companies have no offer yet.
	 * @return string Escaped markup.
	 */
	private static function lede( int $without ): string {
		$live = count( self::picked( self::LIVE, '', '' ) );
		$wait = count( self::picked( self::WAITING, '', '' ) );
		$out  = 0 === $live
			? esc_html__( 'No offer is live.', 'wpcredits-program-manager' )
			/* translators: %s: how many offers a person can claim today. */
			: esc_html( sprintf( _n( '%s offer is live.', '%s offers are live.', $live, 'wpcredits-program-manager' ), number_format_i18n( $live ) ) );

		if ( $wait > 0 ) {
			/* translators: %s: how many offers an Administrator has to review. */
			$out .= ' <a href="' . esc_url( self::address( self::WAITING, '', '' ) ) . '">' . esc_html( sprintf( _n( '%s offer waits for your review.', '%s offers wait for your review.', $wait, 'wpcredits-program-manager' ), number_format_i18n( $wait ) ) ) . '</a>';
		}

		if ( $without > 0 ) {
			/* translators: %s: how many approved companies have an account and no offer. */
			$out .= ' <a href="#' . esc_attr( self::ANCHOR_NONE ) . '">' . esc_html( sprintf( _n( '%s company has no offer yet.', '%s companies have no offer yet.', $without, 'wpcredits-program-manager' ), number_format_i18n( $without ) ) ) . '</a>';
		}

		return $out;
	}

	/**
	 * What the offers of a set have in common, and what happens next.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function purpose( string $show ): string {
		$words = array(
			self::LIVE                         => __( 'These can be claimed today. Open an offer to see who claimed a code.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_DRAFT  => __( 'Nobody can claim these yet. The company completes a draft on its Sponsor Dashboard and sends it for your review.', 'wpcredits-program-manager' ),
			self::WAITING                      => __( 'These wait for you. You approve an offer or send it back on Overview.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_PAUSED => __( 'Nobody can claim these until they are switched on again on the Sponsor Dashboard.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_ENDED  => __( 'Nobody can claim these any more. Whoever claimed a code keeps it.', 'wpcredits-program-manager' ),
		);

		return $words[ $show ] ?? '';
	}

	/**
	 * What an empty set says.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function nothing( string $show ): string {
		$words = array(
			self::LIVE                         => __( 'No offer is live.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_DRAFT  => __( 'No offer is a draft.', 'wpcredits-program-manager' ),
			self::WAITING                      => __( 'No offer waits for review.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_PAUSED => __( 'No offer is paused.', 'wpcredits-program-manager' ),
			WPCPM_Sponsor_Offers::STATE_ENDED  => __( 'No offer has ended.', 'wpcredits-program-manager' ),
		);

		return $words[ $show ] ?? __( 'No sponsor has an offer yet.', 'wpcredits-program-manager' );
	}

	/**
	 * An offer's state in a tag, and beside it that its codes run out.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function state( array $row ): string {
		$state = (string) $row['offer']['state'];
		$tones = array(
			WPCPM_Sponsor_Offers::STATE_LIVE   => 'green',
			WPCPM_Sponsor_Offers::STATE_REVIEW => 'blue',
			WPCPM_Sponsor_Offers::STATE_PAUSED => 'amber',
		);

		if ( WPCPM_Sponsor_Offers::STATE_DRAFT === $state ) {
			return WPCPM_UI::tag( self::draft_word() );
		}

		if ( WPCPM_Sponsor_Offers::STATE_ENDED !== $state && WPCPM_Sponsor_Offers::STATE_ENDED === $row['set'] ) {
			return WPCPM_UI::tag( __( 'Expired', 'wpcredits-program-manager' ) );
		}

		return WPCPM_UI::tag( WPCPM_Sponsor_Offers::state_label( $state ), $tones[ $state ] ?? '' )
			. ( WPCPM_Sponsor_Offers::is_low( $row['offer'], WPCPM_Sponsor_Codes::counts( $row['id'] ) ) ? ' ' . WPCPM_UI::tag( __( 'Running low', 'wpcredits-program-manager' ), 'amber' ) : '' );
	}

	/**
	 * Since when an offer is a draft, or waits, with the way to its review.
	 *
	 * @param array $row A row of `read()`.
	 * @param bool  $way Whether to give that way: an offer's page has it as a button over this.
	 * @return string Escaped markup; '' for one that is neither.
	 */
	private static function since( array $row, bool $way = true ): string {
		$offer = $row['offer'];

		if ( $row['waits'] ) {
			$day = WPCPM_Dates::day( (int) ( $offer['submitted']['at'] ?? 0 ) );
			$new = WPCPM_Sponsor_Offers::STATE_REVIEW === $offer['state'];

			if ( '' === $day ) {
				$words = $new ? __( 'Sent for review.', 'wpcredits-program-manager' ) : __( 'Changes wait for review.', 'wpcredits-program-manager' );
			} else {
				/* translators: %s: a day. */
				$words = sprintf( $new ? __( 'Sent for review %s.', 'wpcredits-program-manager' ) : __( 'Changes sent for review %s.', 'wpcredits-program-manager' ), $day );
			}

			return esc_html( $words ) . ( ! $way ? '' : ' <a href="' . esc_url( self::review_url( $row ) ) . '">' . esc_html( $new ? __( 'Review it on Overview', 'wpcredits-program-manager' ) : __( 'Review them on Overview', 'wpcredits-program-manager' ) ) . '</a>' );
		}

		if ( WPCPM_Sponsor_Offers::STATE_DRAFT !== $offer['state'] || WPCPM_Sponsor_Offers::STATE_ENDED === $row['set'] ) {
			return '';
		}

		// The last step that made it a draft: taken back by the company, sent back by an Administrator, or made.
		$at = 'state-' . WPCPM_Sponsor_Offers::STATE_DRAFT === ( $offer['event']['what'] ?? '' ) ? (int) ( $offer['event']['at'] ?? 0 ) : 0;
		$at = max( $at, (int) $offer['returned'] );
		$at = $at > 0 ? $at : (int) get_post_time( 'U', true, get_post( $row['id'] ) );

		/* translators: %s: a day. */
		return $at > 0 ? esc_html( sprintf( __( 'Draft since %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $at ) ) ) : '';
	}

	/**
	 * The card on Overview where an offer is approved or sent back, at that offer.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Not escaped.
	 */
	private static function review_url( array $row ): string {
		return WPCPM_Administrators_Dashboard::asked_card_url( 'sponsor-offers-review', array(), 'wpcpm-sponsor-offer-' . $row['id'] );
	}

	/**
	 * What a person claimed, when, and what became of it, in a sentence or two.
	 *
	 * @param array $row   A row of `read()`.
	 * @param array $claim One of `claims()`.
	 * @return string
	 */
	private static function claim_words( array $row, array $claim ): string {
		$day    = WPCPM_Dates::day( $claim['at'] );
		$ending = self::is_shared( $row ) ? '' : self::ending( $row, $claim['index'] );

		if ( '' === $ending ) {
			$words = self::is_shared( $row )
				/* translators: 1: a person's name, 2: a day. */
				? sprintf( __( '%1$s claimed the shared code on %2$s.', 'wpcredits-program-manager' ), $claim['name'], $day )
				/* translators: 1: a person's name, 2: a day. */
				: sprintf( __( '%1$s claimed a code on %2$s.', 'wpcredits-program-manager' ), $claim['name'], $day );
		} else {
			/* translators: 1: a person's name, 2: the last four characters of a code, 3: a day. */
			$words = sprintf( __( '%1$s claimed the code ending %2$s on %3$s.', 'wpcredits-program-manager' ), $claim['name'], $ending, $day );
		}

		/* translators: %s: a day. */
		return $words . ( $claim['voided'] > 0 ? ' ' . sprintf( __( 'The claim was voided on %s.', 'wpcredits-program-manager' ), WPCPM_Dates::day( $claim['voided'] ) ) : '' );
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's or the offer's title, and the line under it.
	 *
	 * @param string $page_name The page's H1, escaped markup.
	 * @param string $title     The title, escaped.
	 * @param string $lede      The line under it, escaped.
	 */
	private static function render_head( string $page_name, string $title, string $lede ): void {
		// The anchor a link to the offers running low lands on: each of them is marked in the list.
		echo '<header class="wpcpm-head" id="wpcpm-offers-low"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		echo '<p class="wpcpm-head__title">' . $title . '</p><p class="wpcpm-head__lede">' . $lede . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the callers.
		echo '</div></header>';
	}

	/**
	 * What the page has to say, then what the last press did.
	 *
	 * @param array $frame `render()`'s.
	 * @param bool  $gone  Whether the address asks for an offer the site does not hold: said when no press says more.
	 */
	private static function render_said( array $frame, bool $gone = false ): void {
		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		$status = WPCPM_Flash::take( WPCPM_Sponsors::FLASH );
		$said   = is_scalar( $status ) ? ( WPCPM_Sponsors::messages()[ sanitize_key( (string) $status ) ] ?? null ) : null;

		if ( null === $said && $gone ) {
			$said = array( 'warning', __( 'That offer is no longer on the site.', 'wpcredits-program-manager' ) );
		}

		if ( null !== $said ) {
			echo WPCPM_Dashboard_Card::message( (string) $said[0], (string) $said[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * The states and, under them, the search and the company side by side, in one GET form with one button; then what is
	 * chosen.
	 *
	 * @param string $show    The set shown.
	 * @param string $find    Words to find.
	 * @param string $company The company chosen.
	 * @param array  $state   `list_state()`.
	 */
	private static function render_bar( string $show, string $find, string $company, array $state ): void {
		$items  = array();
		$kept   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$fields = self::fields( $find, $company );

		foreach ( self::sets() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => count( self::picked( $key, '', '' ) ),
				'href'    => self::address( $key, $find, $company, $kept ),
				'current' => $show === $key,
			);
		}

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-sponsor-offers-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().

		if ( self::LIVE !== $show ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		}

		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>' . WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		$without = static function ( string $key ) use ( $show, $find, $company, $kept ): string {
			return self::address( $show, 'find' === $key ? '' : $find, 'company' === $key ? '' : $company, $kept );
		};

		echo WPCPM_UI::chosen( $fields, $without, self::address( $show, '', '', $kept ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().
	}

	/**
	 * The fields that narrow the list: the search, and the companies that have an offer.
	 *
	 * @param string $find    Words to find.
	 * @param string $company The company chosen.
	 * @return array[] As `WPCPM_UI::narrow()` takes them.
	 */
	private static function fields( string $find, string $company ): array {
		$companies = array();

		foreach ( self::read() as $row ) {
			$companies[ $row['offer']['sponsor'] ] = $row['company'];
		}

		// A company an old link asks for that has no offer left is still named, so the reader can take the choice off.
		if ( '' !== $company && ! isset( $companies[ $company ] ) ) {
			$one                   = WPCPM_Sponsors_Index::row( $company );
			$companies[ $company ] = is_array( $one ) && '' !== trim( (string) $one['name'] ) ? trim( (string) $one['name'] ) : $company;
		}

		uasort( $companies, array( self::class, 'by_name' ) );

		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-sponsor-offers-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find by company, offer or person', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
				'attrs' => array( 'placeholder' => __( 'Name or email address', 'wpcredits-program-manager' ) ),
			),
			array(
				'key'     => 'company',
				'id'      => 'wpcpm-sponsor-offers-company',
				'name'    => self::ARG_COMPANY,
				'label'   => __( 'Company', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => __( 'All', 'wpcredits-program-manager' ) ) + $companies,
				'value'   => $company,
			),
		);
	}

	/**
	 * How many more offers match in every state, with the way there: a person who writes in about a code may hold one of an
	 * offer that has ended since.
	 *
	 * @param string $show    The set shown.
	 * @param string $find    Words to find.
	 * @param string $company The company chosen.
	 */
	private static function render_elsewhere( string $show, string $find, string $company ): void {
		$more = ( '' === $find && '' === $company ) || self::ALL === $show ? 0 : count( self::picked( self::ALL, $find, $company ) ) - count( self::picked( $show, $find, $company ) );

		if ( $more < 1 ) {
			return;
		}

		/* translators: %s: how many more offers match a search. "All" is a set's name on the same page. */
		$words = sprintf( _n( '%s more matches under All', '%s more match under All', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) );

		echo WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( self::address( self::ALL, $find, $company ) ) . '">' . esc_html( $words ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
	}

	/**
	 * What a list with no row says. When the search or the company leaves offers of other states out, it says where it
	 * looked and names those states, with the way there: the list opens with one state chosen, so a reader may not know
	 * that it is.
	 *
	 * @param string $show    The set shown.
	 * @param string $find    Words to find.
	 * @param string $company The company chosen.
	 */
	private static function render_nothing( string $show, string $find, string $company ): void {
		if ( '' === $find && '' === $company ) {
			echo WPCPM_UI::list_empty( self::nothing( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$sets   = self::sets();
		$others = self::ALL === $show ? array() : self::picked( self::ALL, $find, $company );
		$count  = count( $others );
		$more   = self::ALL === $show ? array() : WPCPM_UI::wider( 0, $sets[ self::ALL ], '' );

		if ( $count > 0 ) {
			$states = array_intersect_key( $sets, array_flip( array_column( $others, 'set' ) ) );
			$more   = array(
				/* translators: 1: how many offers, 2: the state they are in, or a list of states: "Paused and Ended". */
				'label' => sprintf( _n( 'Show the %1$s offer under %2$s', 'Show the %1$s offers under %2$s', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ), wp_sprintf( '%l', array_values( $states ) ) ),
				'href'  => self::address( 1 === count( $states ) ? (string) key( $states ) : self::ALL, $find, $company ),
			);
		}

		echo WPCPM_UI::none_found( __( 'No offer matches.', 'wpcredits-program-manager' ), self::fields( $find, $company ), $sets[ $show ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().
	}

	/**
	 * The table, an offer a row, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param string   $find    Words to find.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, string $find, array $state, array $page, callable $address ): void {
		$names   = array_column( self::sorts(), 0 );
		$names   = array_combine( array_keys( self::sorts() ), $names );
		$columns = array(
			'offer'   => array(
				'key'    => 'offer',
				'label'  => $names['offer'],
				'kind'   => 'text',
				'header' => 'row',
				'sorts'  => 'offer',
			),
			'company' => array(
				'key'   => 'company',
				'label' => $names['company'],
				'kind'  => 'text',
				'sorts' => 'company',
			),
			'state'   => array(
				'key'   => 'state',
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'kind'  => 'short',
				'joins' => true,
			),
		);

		foreach ( array( 'left', 'claimed', 'void' ) as $key ) {
			$columns[ $key ] = array(
				'key'   => $key,
				'label' => $names[ $key ],
				'kind'  => 'num',
				'sorts' => $key,
			);
		}

		$columns['last'] = array(
			'key'   => 'last',
			'label' => $names['last'],
			'kind'  => 'date',
			'sorts' => 'last',
		);

		$columns = WPCPM_List_State::columns( $columns, $state, $address );
		$chosen  = self::carried();
		$table   = WPCPM_UI::table_open(
			array_values( $columns ),
			array(
				'caption' => __( 'Offers and codes', 'wpcredits-program-manager' ),
				'wide'    => true,
			)
		);

		self::prime( $rows );

		foreach ( $rows as $row ) {
			$cells  = self::cells( $row, $find, $chosen );
			$table .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$table .= WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$table .= WPCPM_UI::row_close();
		}

		echo $table . WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Offers and codes, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The cells of one offer's row.
	 *
	 * @param array  $row    A row of `read()`.
	 * @param string $find   Words to find.
	 * @param array  $chosen `carried()`.
	 * @return string[] Escaped markup, by column.
	 */
	private static function cells( array $row, string $find, array $chosen ): array {
		$shared = self::is_shared( $row );
		$counts = WPCPM_Sponsor_Codes::counts( $row['id'] );
		$since  = self::since( $row );
		$found  = '' === $find ? array() : self::of_person( self::claims( $row ), $find );

		// Whoever searched for a person opens the page that person is on.
		$href = WPCPM_List_State::address( self::url( $row['id'], array() === $found ? '' : self::PART_CLAIMS ), $chosen );
		$name = '<a href="' . esc_url( $href ) . '">' . WPCPM_UI::breakable( $row['title'] ) . '</a>' . ( '' === $since ? '' : WPCPM_UI::cell_sub( '', $since ) );

		foreach ( array_slice( $found, 0, self::NAMED ) as $claim ) {
			$name .= WPCPM_UI::cell_sub( self::claim_words( $row, $claim ) );
		}

		$more = count( $found ) - self::NAMED;

		if ( $more > 0 ) {
			/* translators: %s: how many more people who match a search claimed from an offer. */
			$name .= WPCPM_UI::cell_sub( '', '<a href="' . esc_url( $href ) . '">' . esc_html( sprintf( _n( '%s more on the offer\'s page', '%s more on the offer\'s page', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) ) ) . '</a>' );
		}

		return array(
			'offer'   => $name,
			'company' => self::company_link( $row ),
			'state'   => self::state( $row ),
			'left'    => $shared ? esc_html__( 'Shared code', 'wpcredits-program-manager' ) : esc_html( number_format_i18n( (int) $counts['available'] ) ),
			'claimed' => esc_html( number_format_i18n( self::claimed( $row ) ) ),
			'void'    => $shared ? '' : esc_html( number_format_i18n( (int) $counts['void'] ) ),
			'last'    => self::last_day( $row ),
		);
	}

	/**
	 * An offer's company as the way to its page, and that it is a test one.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function company_link( array $row ): string {
		$name = WPCPM_UI::breakable( $row['company'] );
		$href = null === WPCPM_Sponsors_Index::row( $row['offer']['sponsor'] ) ? '' : WPCPM_Sponsor_Record_View::url( (string) $row['offer']['sponsor'] );

		return ( '' === $href ? $name : '<a href="' . esc_url( $href ) . '">' . $name . '</a>' ) . ( $row['test'] ? ' ' . WPCPM_UI::tag( __( 'Test', 'wpcredits-program-manager' ) ) : '' );
	}

	/**
	 * An offer's last day.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function last_day( array $row ): string {
		$day = (string) $row['offer']['expires'];

		return '' === $day ? esc_html__( 'None', 'wpcredits-program-manager' ) : WPCPM_UI::whole( '' !== WPCPM_Dates::day( $day ) ? WPCPM_Dates::day( $day ) : $day );
	}

	/**
	 * The approved companies that have an account and no offer, each with the press that makes its first one. Drawn only
	 * while there is one.
	 *
	 * @param string[] $companies `without_offer()`.
	 */
	private static function render_without( array $companies ): void {
		if ( array() === $companies ) {
			return;
		}

		$chosen = self::carried();
		$out    = '<section class="wpcpm-sponsor-offers__none" aria-labelledby="' . esc_attr( self::ANCHOR_NONE ) . '">'
			. WPCPM_UI::heading( __( 'Companies with no offer yet', 'wpcredits-program-manager' ), 'h2', self::ANCHOR_NONE )
			. WPCPM_UI::intro( __( 'Create the first offer makes a draft for the company. Nobody gets an email: tell the company to complete it on its Sponsor Dashboard and send it for review.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::list_open( array( 'titles' => 'names' ) );

		foreach ( $companies as $key => $name ) {
			$button = WPCPM_UI::button(
				array(
					'label'   => __( 'Create the first offer', 'wpcredits-program-manager' ),
					'kind'    => 'secondary',
					/* translators: %s: a company's name. Read after "Create the first offer". */
					'context' => sprintf( __( 'for %s', 'wpcredits-program-manager' ), $name ),
					'side'    => 'front',
				)
			);

			$out .= WPCPM_UI::row(
				array(
					'name_html' => WPCPM_UI::breakable( $name ),
					'href'      => WPCPM_Sponsor_Record_View::url( (string) $key ),
					'tag'       => WPCPM_Sponsors_Index::is_test( (string) $key ) ? array( 'words' => __( 'Test', 'wpcredits-program-manager' ) ) : null,
					'actions'   => array( self::form( WPCPM_Sponsors::ACTION_SEED, (string) $key, array( 'wpcpm_sponsor' => (string) $key ), $button, __( 'Creating', 'wpcredits-program-manager' ), $chosen ) ),
				)
			);
		}

		echo $out . WPCPM_UI::list_close() . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in form().
	}

	/**
	 * A press of the Sponsors module, with the way back to this view as it stands.
	 *
	 * @param string   $action  The handler's action; its nonce is the action, then what it acts on.
	 * @param string   $on      What it acts on, as the nonce names it.
	 * @param string[] $fields  What the handler reads, name => value.
	 * @param string   $button  The button, escaped markup.
	 * @param string   $busy    What the button says while the press is on its way.
	 * @param array    $chosen  `carried()`, with ARG_ONE on an offer's page.
	 * @param string   $confirm The question asked first, '' for none.
	 * @return string Escaped markup.
	 */
	private static function form( string $action, string $on, array $fields, string $button, string $busy, array $chosen, string $confirm = '' ): string {
		$show = (string) $chosen[ self::ARG_SHOW ];
		unset( $chosen[ self::ARG_SHOW ] );

		ob_start();
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $busy ),
			'' !== $confirm ? ' data-wpcpm-confirm="' . esc_attr( $confirm ) . '"' : ''
		);
		echo WPCPM_UI::nonce( $action . '_' . $on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().

		foreach ( array( 'action' => $action ) + $fields as $name => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		WPCPM_Return::view_field( self::VIEW, '', $show, $chosen );

		return (string) ob_get_clean() . $button . '</form>';
	}

	/*
	 * One offer
	 * --------------------------------------------------------------------
	 */

	/**
	 * One of an offer's two pages: what it offers with its numbers, or who claimed.
	 *
	 * @param array $row   A row of `read()`.
	 * @param array $frame `render()`'s.
	 */
	private static function render_one( array $row, array $frame ): void {
		$chosen = self::carried();
		$part   = self::PART_CLAIMS === self::asked( self::ARG_PART ) ? self::PART_CLAIMS : '';
		/* translators: %s: a company's name, a link to its page. */
		$lede = sprintf( esc_html__( 'An offer of %s.', 'wpcredits-program-manager' ), self::company_link( $row ) ) . ' ' . self::back_link( $chosen );

		self::render_head( (string) $frame['page_name'], WPCPM_UI::breakable( $row['title'] ), $lede );
		self::render_said( $frame );

		echo WPCPM_UI::item_open( 'wpcpm-sponsor-offer', 'wpcpm-sponsor-offer-' . $row['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		self::render_pages( $row, $part, $chosen );

		if ( self::PART_CLAIMS === $part ) {
			self::render_claims( $row, $chosen );
		} else {
			self::render_ways( $row );
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in facts(), numbers() and the parts.
			echo WPCPM_UI::heading( __( 'The offer', 'wpcredits-program-manager' ), 'h2' ) . WPCPM_UI::facts( self::facts( $row ) );
			echo WPCPM_UI::heading( __( 'Codes', 'wpcredits-program-manager' ), 'h2' ) . WPCPM_UI::facts( self::numbers( $row ) ) . self::void_line( $row, $chosen );
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '</article>';
	}

	/**
	 * The ways to an offer's two pages. The count is of every claim, the void ones too: it is how many rows the page has.
	 *
	 * @param array  $row    A row of `read()`.
	 * @param string $part   The page shown.
	 * @param array  $chosen `carried()`.
	 */
	private static function render_pages( array $row, string $part, array $chosen ): void {
		$items = array(
			array(
				'label'   => __( 'Offer', 'wpcredits-program-manager' ),
				'href'    => WPCPM_List_State::address( self::url( $row['id'] ), $chosen ),
				'current' => '' === $part,
			),
			array(
				'label'   => __( 'Who claimed', 'wpcredits-program-manager' ),
				'href'    => WPCPM_List_State::address( self::url( $row['id'], self::PART_CLAIMS ), $chosen ),
				'current' => self::PART_CLAIMS === $part,
				'count'   => count( WPCPM_Sponsor_Codes::claims( $row['id'] ) ),
			),
		);

		$pages = WPCPM_UI::pages(
			array(
				'label' => $row['title'],
				'items' => $items,
			)
		);

		echo $pages; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
	}

	/**
	 * The way back from an offer's page to the list as it stood.
	 *
	 * @param array $chosen `carried()`.
	 * @return string Escaped markup.
	 */
	private static function back_link( array $chosen ): string {
		$back = WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $chosen );

		return '<a href="' . esc_url( $back ) . '">' . esc_html__( 'Back to Offers and codes', 'wpcredits-program-manager' ) . '</a>';
	}

	/**
	 * What can be done about an offer, each where it is done: its review on Overview, everything else on the Sponsor Dashboard.
	 *
	 * @param array $row A row of `read()`.
	 */
	private static function render_ways( array $row ): void {
		$ways = array();

		if ( $row['waits'] ) {
			$ways[] = WPCPM_UI::button(
				array(
					'label' => __( 'Review it on Overview', 'wpcredits-program-manager' ),
					'kind'  => 'primary',
					'href'  => self::review_url( $row ),
					'side'  => 'front',
				)
			);
		}

		$ways[] = WPCPM_UI::button(
			array(
				'label' => __( 'Open it on the Sponsor Dashboard', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => (string) WPCPM_Sponsors_Dashboard::card_url( 'offers', (string) $row['offer']['sponsor'] ),
				'side'  => 'front',
			)
		);

		echo WPCPM_UI::actions( $ways, __( 'You change, pause or end an offer on the company\'s Sponsor Dashboard.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * What an offer is: the short facts first, then its texts as the people it is open to read them. A shared code is left out:
	 * its last four characters are with the numbers.
	 *
	 * @param array $row A row of `read()`.
	 * @return array[] As `WPCPM_UI::facts()` takes them.
	 */
	private static function facts( array $row ): array {
		$offer = $row['offer'];
		$since = self::since( $row, false );
		$open  = array( __( 'Current students', 'wpcredits-program-manager' ) );

		if ( in_array( 'mentors', (array) $offer['audience'], true ) ) {
			$open[] = __( 'mentors', 'wpcredits-program-manager' );
		}

		if ( in_array( 'managers', (array) $offer['audience'], true ) ) {
			$open[] = __( 'the program team', 'wpcredits-program-manager' );
		}

		$facts = array(
			array(
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'html'  => self::state( $row ) . ( '' === $since ? '' : WPCPM_UI::cell_sub( '', $since ) ),
			),
			array(
				'label' => __( 'Open to', 'wpcredits-program-manager' ),
				'value' => implode( ', ', $open ),
			),
			array(
				'label' => __( 'Last day', 'wpcredits-program-manager' ),
				'html'  => self::last_day( $row ),
			),
			array(
				'label' => __( 'Kind', 'wpcredits-program-manager' ),
				'value' => self::is_shared( $row ) ? __( 'One code or link everyone uses', 'wpcredits-program-manager' ) : __( 'A pool of one-time codes, one per person', 'wpcredits-program-manager' ),
			),
		);

		if ( ! self::is_shared( $row ) ) {
			$facts[] = array(
				'label' => __( 'Warns the company at', 'wpcredits-program-manager' ),
				/* translators: %d: the number of codes. */
				'value' => sprintf( _n( '%d code left', '%d codes left', (int) $offer['low'], 'wpcredits-program-manager' ), (int) $offer['low'] ),
			);
		}

		if ( '' !== trim( (string) $offer['url'] ) ) {
			$facts[] = array(
				'label' => __( 'Link', 'wpcredits-program-manager' ),
				'html'  => '<a href="' . esc_url( (string) $offer['url'] ) . '">' . WPCPM_UI::breakable( (string) $offer['url'] ) . '</a>',
				'long'  => true,
			);
		}

		$texts = array(
			'text'         => __( 'What it gives', 'wpcredits-program-manager' ),
			'instructions' => __( 'How to redeem it', 'wpcredits-program-manager' ),
		);

		foreach ( $texts as $key => $label ) {
			$text    = trim( (string) $offer[ $key ] );
			$facts[] = array(
				'label' => $label,
				'value' => $text,
				'none'  => __( 'Not written yet.', 'wpcredits-program-manager' ),
				'wide'  => mb_strlen( $text ) > self::LONG,
			);
		}

		return $facts;
	}

	/**
	 * An offer's numbers.
	 *
	 * @param array $row A row of `read()`.
	 * @return array[] As `WPCPM_UI::facts()` takes them.
	 */
	private static function numbers( array $row ): array {
		$claimed = self::claimed( $row );

		if ( self::is_shared( $row ) ) {
			$numbers = array(
				array(
					'label' => __( 'Taken by', 'wpcredits-program-manager' ),
					/* translators: %s: how many people. */
					'value' => sprintf( _n( '%s person', '%s people', $claimed, 'wpcredits-program-manager' ), number_format_i18n( $claimed ) ),
				),
			);
			$code    = (string) WPCPM_Sponsor_Codes::shared( $row['id'] );

			// Everyone has the same code, so its ending is said once, here. The ending of a link says nothing.
			if ( '' !== $code && false === strpos( $code, '://' ) ) {
				$numbers[] = array(
					'label' => __( 'Code ends in', 'wpcredits-program-manager' ),
					'html'  => self::ending_words( self::ending( $row, WPCPM_Sponsor_Codes::SHARED_INDEX ) ),
				);
			}

			return $numbers;
		}

		$counts = WPCPM_Sponsor_Codes::counts( $row['id'] );
		$held   = (int) WPCPM_Sponsor_Codes::held_count( $row['id'] );
		$pairs  = array(
			array( __( 'Codes left', 'wpcredits-program-manager' ), (int) $counts['available'] ),
			array( __( 'Claimed', 'wpcredits-program-manager' ), $claimed ),
			array( __( 'Void', 'wpcredits-program-manager' ), (int) $counts['void'] ),
			array( __( 'In all', 'wpcredits-program-manager' ), (int) $counts['total'] ),
		);

		if ( $held > 0 ) {
			$pairs[] = array( __( 'New codes that wait for review', 'wpcredits-program-manager' ), $held );
		}

		return array_map(
			static function ( array $pair ): array {
				return array(
					'label' => $pair[0],
					'value' => number_format_i18n( $pair[1] ),
				);
			},
			$pairs
		);
	}

	/**
	 * Why the count on Who claimed is more than the number of those who claimed, while a claim of the offer is void, and the
	 * way to the claims: that page lists the void ones too.
	 *
	 * @param array $row    A row of `read()`.
	 * @param array $chosen `carried()`.
	 * @return string Escaped markup; '' while no claim is void.
	 */
	private static function void_line( array $row, array $chosen ): string {
		$claims = WPCPM_Sponsor_Codes::claims( $row['id'] );
		$voided = count( array_filter( array_column( $claims, 'v' ) ) );

		if ( $voided < 1 ) {
			return '';
		}

		/* translators: 1: how many claims are void, 2: how many claims there are. */
		$words = sprintf( __( 'Void claims do not count as claimed: %1$s of %2$s.', 'wpcredits-program-manager' ), number_format_i18n( $voided ), number_format_i18n( count( $claims ) ) );
		$link  = '<a href="' . esc_url( WPCPM_List_State::address( self::url( $row['id'], self::PART_CLAIMS ), $chosen ) ) . '">' . esc_html__( 'Show who claimed', 'wpcredits-program-manager' ) . '</a>';

		return WPCPM_UI::intro( '', 'muted', '', esc_html( $words ) . ' ' . $link );
	}

	/**
	 * Who claimed, a page at a time, each with Void while the claim stands. The people the list was searched for come first.
	 *
	 * @param array $row    A row of `read()`.
	 * @param array $chosen `carried()`.
	 */
	private static function render_claims( array $row, array $chosen ): void {
		self::prime( array( $row ), true );

		$claims = self::claims( $row );
		$found  = self::of_person( $claims, (string) $chosen[ self::ARG_FIND ] );

		if ( array() === $claims ) {
			echo WPCPM_UI::list_empty( __( 'Nobody has claimed a code yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$rest = array_values(
			array_filter(
				$claims,
				static function ( array $claim ) use ( $found ): bool {
					return ! in_array( $claim, $found, true );
				}
			)
		);

		$state   = WPCPM_List_State::read( self::PREFIX_CLAIMS, array( 'day' ), 'day', 'desc', null, get_current_user_id() );
		$page    = WPCPM_List_State::slice( array_merge( $found, $rest ), $state );
		$here    = $chosen + array(
			self::ARG_ONE  => (string) $row['id'],
			self::ARG_PART => self::PART_CLAIMS,
		);
		$address = static function ( array $list_args ) use ( $here ): string {
			return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $here + $list_args );
		};
		$voided  = count( array_filter( array_column( $claims, 'voided' ) ) );
		$own     = array() !== array_diff( array_column( $claims, 'index' ), array( WPCPM_Sponsor_Codes::SHARED_INDEX ) );
		$columns = self::claim_columns( $voided > 0, $own );
		$table   = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Who claimed', 'wpcredits-program-manager' ) ) );
		$here   += WPCPM_List_State::args( $state );

		foreach ( $page['rows'] as $claim ) {
			$cells  = self::claim_cells( $row, $claim, in_array( $claim, $found, true ), $here );
			$table .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$table .= WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$table .= WPCPM_UI::row_close();
		}

		$does = $own
			? __( 'Void frees the person to claim again. The code stays void, so nobody else gets it. Nobody gets an email.', 'wpcredits-program-manager' )
			: __( 'Void frees the person to claim again. The shared code or link still works for everyone who has it. Nobody gets an email.', 'wpcredits-program-manager' );

		/* translators: %s: how many claims an offer has, the void ones too. */
		$words = sprintf( _n( '%s claim', '%s claims', count( $claims ), 'wpcredits-program-manager' ), number_format_i18n( count( $claims ) ) );

		if ( $voided > 0 ) {
			/* translators: 1: how many claims, in words: "26 claims", 2: how many of them are void. */
			$words = sprintf( __( '%1$s, %2$s void', 'wpcredits-program-manager' ), $words, number_format_i18n( $voided ) );
		}

		echo WPCPM_UI::list_head( $words, '', $does ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().
		echo $table . WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Who claimed, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		// The claims can be a long list: whoever read to its end goes back from here.
		echo WPCPM_UI::intro( '', 'muted', '', self::back_link( $chosen ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in back_link().
	}

	/**
	 * The columns of the claims.
	 *
	 * @param bool $voided Whether one of them was voided: only then a column says which.
	 * @param bool $own    Whether one of them has a code of its own: only then a column says how it ends.
	 * @return array[]
	 */
	private static function claim_columns( bool $voided, bool $own ): array {
		$columns = array(
			'person' => array(
				'key'    => 'person',
				'label'  => __( 'Name', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			'email'  => array(
				'key'   => 'email',
				'label' => __( 'Email address', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			'day'    => array(
				'key'   => 'day',
				'label' => __( 'Claimed on', 'wpcredits-program-manager' ),
				'kind'  => 'date',
			),
			'ending' => array(
				'key'   => 'ending',
				'label' => __( 'Code ends in', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			'state'  => array(
				'key'   => 'state',
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			'action' => array(
				'key'   => 'action',
				'label' => '',
				'kind'  => 'action',
				// On a phone the press stands on the line of the person it is about.
				'joins' => true,
			),
		);

		if ( ! $voided ) {
			unset( $columns['state'] );
		}

		if ( ! $own ) {
			unset( $columns['ending'] );
		}

		return $columns;
	}

	/**
	 * The cells of one claim.
	 *
	 * @param array $row   A row of `read()`.
	 * @param array $claim One of `claims()`.
	 * @param bool  $found Whether the list was searched for this person.
	 * @param array $here  This page's address, by argument.
	 * @return string[] Escaped markup, by column.
	 */
	private static function claim_cells( array $row, array $claim, bool $found, array $here ): array {
		$void = '';

		if ( 0 === $claim['voided'] ) {
			$button = WPCPM_UI::button(
				array(
					'label'   => __( 'Void', 'wpcredits-program-manager' ),
					'kind'    => 'quiet-danger',
					/* translators: %s: the person whose claim it is. Read after "Void". */
					'context' => sprintf( __( 'the claim of %s', 'wpcredits-program-manager' ), $claim['name'] ),
					'side'    => 'front',
				)
			);
			$fields = array(
				'wpcpm_offer' => (string) $row['id'],
				'wpcpm_user'  => (string) $claim['user'],
			);
			$void   = self::form( WPCPM_Sponsors::ACTION_CLAIM_VOID, $row['id'] . '_' . $claim['user'], $fields, $button, __( 'Voiding', 'wpcredits-program-manager' ), $here, WPCPM_Sponsors::void_question( $row['offer'], $claim['user'] ) );
		}

		return array(
			'person' => WPCPM_UI::breakable( $claim['name'] ) . ( $found ? WPCPM_UI::cell_sub( __( 'Matches your search', 'wpcredits-program-manager' ) ) : '' ),
			'email'  => '' === $claim['email'] ? '' : '<a href="' . esc_url( 'mailto:' . $claim['email'] ) . '">' . WPCPM_UI::breakable( $claim['email'] ) . '</a>',
			'day'    => WPCPM_UI::whole( WPCPM_Dates::day( $claim['at'] ) ),
			'ending' => WPCPM_Sponsor_Codes::SHARED_INDEX === $claim['index'] ? '' : self::ending_words( self::ending( $row, $claim['index'] ) ),
			/* translators: %s: a day. */
			'state'  => $claim['voided'] > 0 ? esc_html( sprintf( __( 'Voided %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $claim['voided'] ) ) ) : esc_html__( 'Claimed', 'wpcredits-program-manager' ),
			'action' => $void,
		);
	}
}
