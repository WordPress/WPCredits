<?php
/**
 * Administrator Dashboard - the Sponsors view (1.123.143).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every company that sponsors the program, at `?wpcpm_view=sponsors`: what the wp-admin Sponsors screen's Sponsors, Accounts
 * and Agreements tabs held in three lists. A company opens on a page of its own (`WPCPM_Sponsor_Record_View`), and several
 * can be given an account or an invitation at once (`WPCPM_Sponsors_Bulk_View`).
 *
 * **The view:** the head says how many companies are Approved and how many of those have no account, with **Add a sponsor**
 * on top. The bar holds the status, each with its count, which neither a search nor a narrowing changes; under it the
 * search and the three fields that narrow the list, always in view. Then one table, a company a row: its status, its
 * accounts or why it has none, its agreement, its Administrator, and what its record misses.
 *
 * **Under the list, only while there is one:** the accounts that act for no company, the accounts locked for the rest of the
 * day, what sponsors said lately, the terms about to end, and, while Sponsor tiers is on, the listing for the handbook.
 *
 * A test company is in the list, marked, and in no count. No email address is printed: the search finds a company by one.
 */
final class WPCPM_Sponsors_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'sponsors';

	/** The list's address arguments start with it. */
	const PREFIX = 'wpcpm_sponsors';

	/** The status shown, one of the list's own names (`statuses()`); the Approved ones without it. */
	const ARG_SHOW = 'wpcpm_sponsors_show';

	/** Words to find in a company's name, its contact or its accounts. */
	const ARG_FIND = 'wpcpm_sponsors_find';

	/** Whether it has an account: `none`, `never` (never invited) or `sent`. */
	const ARG_ACCOUNT = 'wpcpm_sponsors_account';

	/** Where its agreement stands: `none`, `waiting`, `force` or `ended`. */
	const ARG_AGREEMENT = 'wpcpm_sponsors_agreement';

	/** Its Administrator: an account's ID, or `none` for nobody. */
	const ARG_ADMIN = 'wpcpm_sponsors_admin';

	/** Opens the form that adds a company, in the list's place. */
	const ARG_ADD = 'wpcpm_sponsors_add';

	/** The choice for a company with nothing: no status, no account, no agreement, no Administrator. */
	const NONE = 'none';

	/** Every status. */
	const EVERY = 'all';

	/** The status the list opens with. */
	const APPROVED = 'approved';

	/** The sort by the last invitation, which has no column. */
	const INVITED = 'invited';

	/** Where the mail's queue leaves what its own two buttons did. */
	const CHANNEL = 'wpcpm_sponsors_list';

	/** The most accounts of one company a row names. */
	const NAMED = 3;

	/**
	 * The list as this request read it (`read()`); null before it does.
	 *
	 * @var array|null
	 */
	private static $list = null;

	/**
	 * Whether the view is the page's: only once the sponsors' move to the site is complete, so the list holds them all.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_Sponsors_Migration' ) && ! empty( WPCPM_Sponsors_Migration::report()['complete'] );
	}

	/**
	 * Read the list anew.
	 */
	public static function forget(): void {
		self::$list = null;

		WPCPM_Sponsors_Bulk::forget();
	}

	/**
	 * Draw the view: one company's page when the address names one, the form that adds one when it asks for it, else the
	 * list.
	 *
	 * @param array $frame `page_name` and `messages`, as `WPCPM_Administrators_Dashboard::people_frame()` gives them, and
	 *                     the rows of the two cards under the list, `interests` and `tiers_ending`, which the dashboard
	 *                     has read for its counts; read here when they are not given.
	 */
	public static function render( array $frame = array() ): void {
		if ( ! self::shown() || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		if ( self::hands_over( $frame ) ) {
			return;
		}

		$chosen = self::choices();
		$state  = self::list_state( get_current_user_id() );
		$link   = static function ( array $list_args ) use ( $chosen ): string {
			return self::address( $chosen, $list_args );
		};
		$here   = $link( WPCPM_List_State::args( $state ) );

		// A press for several companies opens its own page in the list's place, to check before it is done.
		if ( WPCPM_Sponsors_Bulk_View::render_check( $here, (string) $frame['page_name'] ) ) {
			return;
		}

		self::render_head( (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		WPCPM_Sponsors_Bulk_View::render_outcome( WPCPM_Sponsors_Bulk_View::is_asked() );
		self::render_mail( $chosen, $here );

		// The companies the choices leave, in the order asked, and of them the page asked.
		$picked = self::ordered( self::picked( $chosen ), $state );
		$page   = WPCPM_List_State::slice( $picked, $state );

		// One choice taken off, or all of them: the status and the sort stay, and the list starts at its first page.
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$without = static function ( string $key ) use ( $chosen, $first ): string {
			return self::address( array( $key => '' ) + $chosen, $first );
		};
		$fields  = self::fields( $chosen );

		self::render_bar( $chosen, $fields, $state );
		echo WPCPM_UI::chosen( $fields, $without, self::address( array( 'show' => $chosen['show'] ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() !== $picked ) {
			echo WPCPM_UI::list_head( self::how_many( $picked ), '', __( 'Press a name to open one company, with everything about it.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().
		}

		self::render_list( $page, $state, $link, $picked, $chosen );
		self::render_loose_accounts();
		self::render_locked();
		// The dashboard has read both for its counts, and hands them on.
		WPCPM_Administrators_Cards::render_interests( $frame['interests'] ?? WPCPM_Administrators_Cards::interests() );
		WPCPM_Administrators_Cards::render_tiers_ending( $frame['tiers_ending'] ?? WPCPM_Administrators_Cards::tiers_ending() );
		self::render_listing();
	}

	/**
	 * Draw one company's page, or the form that adds one, when the address asks for it.
	 *
	 * @param array $frame The page's name and its messages.
	 * @return bool False when it asks for the list.
	 */
	private static function hands_over( array $frame ): bool {
		if ( '' !== self::asked( self::ARG_ADD ) ) {
			WPCPM_Sponsor_Record_View::render_add( $frame );

			return true;
		}

		$key = self::asked( WPCPM_Administrators_Dashboard::ARG_SPONSOR );

		if ( '' === $key && '' === self::asked( WPCPM_Admin_Redirects::ARG_SPONSOR_PAPER ) ) {
			return false;
		}

		// A report's address names no company: the page finds the one it was written for.
		WPCPM_Sponsor_Record_View::render( $key, $frame );

		return true;
	}

	/*
	 * What the list holds
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every company with what its row, the fields and the order read of it, by name. Read once a request.
	 *
	 * @return array{companies: array[], facts: array[]} `companies`: by key, each one of `WPCPM_Sponsors_Bulk::companies()`
	 *               with `test`, `show` (its status, by the filter's name), `fold` (its name, to compare), `papers` (its
	 *               agreement's choices), `paper` (the agreement's summary), `admin` (its Administrator's account, ''
	 *               for nobody), `admin_name`, `gaps` (what its record misses, or null when that does not matter now) and
	 *               `invited` (when an account of it was invited last). `facts`: the accounts' invitations, by ID.
	 */
	private static function read(): array {
		if ( null !== self::$list ) {
			return self::$list;
		}

		$companies = WPCPM_Sponsors_Bulk::companies();
		$papers    = WPCPM_Sponsor_Agreement::summaries();
		$statuses  = array_flip( self::statuses() );
		$ids       = array();

		foreach ( $companies as $company ) {
			$ids = array_merge( $ids, array_column( $company['accounts'], 'ID' ) );
		}

		$facts = WPCPM_Invites::facts( $ids );

		// Each company's logo is an option of its own: one query for them all.
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array_map( array( 'WPCPM_Sponsors_Index', 'logo_option' ), array_map( 'strval', array_keys( $companies ) ) ) );
		}

		foreach ( $companies as $key => $company ) {
			$paper = $papers[ $key ] ?? array( 'state' => WPCPM_Sponsor_Agreement::SUMMARY_NONE );
			$when  = 0;

			foreach ( $company['accounts'] as $user ) {
				$when = max( $when, (int) ( $facts[ (int) $user->ID ]['invited'] ?? 0 ) );
			}

			$manager           = trim( (string) $company['row']['manager'] );
			$companies[ $key ] = array(
				'test'       => WPCPM_Sponsors_Index::is_test( $company['row'] ),
				'show'       => (string) ( $statuses[ $company['state'] ] ?? self::NONE ),
				'fold'       => self::fold( $company['name'] ),
				'paper'      => $paper,
				'papers'     => self::papers( $paper ),
				'admin'      => $manager,
				'admin_name' => '' === $manager ? '' : WPCPM_Sponsors_Index::manager_label( $company['row'] ),
				'gaps'       => self::gaps( $company ),
				'invited'    => $when,
			) + $company;
		}

		uasort(
			$companies,
			static function ( array $a, array $b ): int {
				$by = strcmp( $a['fold'], $b['fold'] );

				return 0 !== $by ? $by : strcmp( $a['key'], $b['key'] );
			}
		);

		self::$list = array(
			'companies' => $companies,
			'facts'     => $facts,
		);

		return self::$list;
	}

	/**
	 * The statuses a company can have, by the name the address gives each: `approved`, `in-review` and so on.
	 *
	 * @return array<string, string>
	 */
	private static function statuses(): array {
		$out = array();

		foreach ( WPCPM_Sponsors_Index::STATUSES as $status ) {
			$out[ str_replace( ' ', '-', strtolower( $status ) ) ] = $status;
		}

		return $out;
	}

	/**
	 * A status in the reader's language. A word that is none of the five is shown as it was written.
	 *
	 * @param string $status The status as the record holds it.
	 * @return string
	 */
	private static function status_label( string $status ): string {
		$labels = array(
			'Approved'           => __( 'Approved', 'wpcredits-program-manager' ),
			'In review'          => __( 'In review', 'wpcredits-program-manager' ),
			'Paused'             => __( 'Paused', 'wpcredits-program-manager' ),
			'Not Moving Forward' => __( 'Not Moving Forward', 'wpcredits-program-manager' ),
			'Rejected'           => __( 'Rejected', 'wpcredits-program-manager' ),
			''                   => __( 'No status', 'wpcredits-program-manager' ),
		);

		return $labels[ $status ] ?? $status;
	}

	/**
	 * The choices of the Agreement field a company is under: one in force with a new document waiting is under two.
	 *
	 * @param array $paper Its agreement's summary.
	 * @return string[]
	 */
	private static function papers( array $paper ): array {
		$by  = array(
			WPCPM_Sponsor_Agreement::SUMMARY_SUBMITTED => 'waiting',
			WPCPM_Sponsor_Agreement::SUMMARY_ACCEPTED  => 'force',
			WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE   => 'force',
			WPCPM_Sponsor_Agreement::SUMMARY_REVOKED   => 'ended',
		);
		$out = array( $by[ $paper['state'] ] ?? self::NONE );

		if ( ! empty( $paper['pending_id'] ) && 'force' === $out[0] ) {
			$out[] = 'waiting';
		}

		return $out;
	}

	/**
	 * What a company's record misses, for the company to be shown and reached: only while it is Approved or can become so.
	 *
	 * @param array $company One of `WPCPM_Sponsors_Bulk::companies()`.
	 * @return string[]|null Words for the middle of a sentence; null for a company that is paused, refused or not moving on.
	 */
	private static function gaps( array $company ): ?array {
		$row = $company['row'];

		if ( in_array( $company['state'], array( 'Paused', 'Not Moving Forward', 'Rejected' ), true ) ) {
			return null;
		}

		$out = array();

		if ( '' === $company['person'] ) {
			$out[] = __( 'contact person', 'wpcredits-program-manager' );
		}

		if ( '' === $company['email'] ) {
			$out[] = __( 'contact email', 'wpcredits-program-manager' );
		}

		if ( '' === trim( (string) $row['website'] ) ) {
			$out[] = __( 'website', 'wpcredits-program-manager' );
		}

		if ( '' === trim( (string) $row['product_type'] ) ) {
			$out[] = __( 'product', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Sponsors_Index::logo_record( $company['key'] )['colour'] < 1 ) {
			$out[] = __( 'logo', 'wpcredits-program-manager' );
		}

		return $out;
	}

	/**
	 * The companies some choices leave, by name.
	 *
	 * @param array<string, string> $chosen `choices()`.
	 * @return array[]
	 */
	private static function picked( array $chosen ): array {
		$list = self::read();
		$find = self::fold( $chosen['find'] );
		$out  = array();

		foreach ( $list['companies'] as $company ) {
			if ( self::EVERY !== $chosen['show'] && $chosen['show'] !== $company['show'] ) {
				continue;
			}

			if ( '' !== $chosen['account'] && ! self::has_account( $company, $chosen['account'], $list['facts'] ) ) {
				continue;
			}

			if ( '' !== $chosen['agreement'] && ! in_array( $chosen['agreement'], $company['papers'], true ) ) {
				continue;
			}

			if ( '' !== $chosen['admin'] && ( self::NONE === $chosen['admin'] ? '' : $chosen['admin'] ) !== $company['admin'] ) {
				continue;
			}

			if ( '' === $find || false !== strpos( self::words_of( $company ), $find ) ) {
				$out[] = $company;
			}
		}

		return $out;
	}

	/**
	 * Whether a company is under a choice of the Account field.
	 *
	 * @param array   $company The company.
	 * @param string  $choice  `none`, `never` or `sent`.
	 * @param array[] $facts   The accounts' invitations, by ID.
	 * @return bool
	 */
	private static function has_account( array $company, string $choice, array $facts ): bool {
		if ( self::NONE === $choice ) {
			return array() === $company['accounts'];
		}

		foreach ( $company['accounts'] as $user ) {
			if ( ( 'sent' === $choice ) === ( (int) ( $facts[ (int) $user->ID ]['invited'] ?? 0 ) > 0 ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What the search reads of a company: its name and key, its contact, and the accounts that act for it.
	 *
	 * @param array $company The company.
	 * @return string
	 */
	private static function words_of( array $company ): string {
		$words = array( $company['name'], $company['key'], $company['person'], (string) $company['row']['contact_email'] );

		foreach ( $company['accounts'] as $user ) {
			array_push( $words, $user->display_name, $user->user_login, $user->user_email );
		}

		return self::fold( implode( ' ', $words ) );
	}

	/**
	 * Words as they are compared: with no accents and in one letter case.
	 *
	 * @param string $text The words.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( trim( $text ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * How many companies each choice of the filter has, whatever else is chosen. A test company is in none.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		$out = array_fill_keys( array_merge( array_keys( self::statuses() ), array( self::NONE, self::EVERY ) ), 0 );

		foreach ( self::read()['companies'] as $company ) {
			if ( ! $company['test'] ) {
				++$out[ $company['show'] ];
				++$out[ self::EVERY ];
			}
		}

		return $out;
	}

	/*
	 * The address
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the address, or a form, chose. A choice the list does not have is none.
	 *
	 * @param array|null $from The fields posted, whose nonce the caller has checked; null reads the address.
	 * @return array{show: string, find: string, account: string, agreement: string, admin: string}
	 */
	private static function choices( ?array $from = null ): array {
		$show      = self::asked( self::ARG_SHOW, $from );
		$account   = self::asked( self::ARG_ACCOUNT, $from );
		$agreement = self::asked( self::ARG_AGREEMENT, $from );
		$admin     = self::asked( self::ARG_ADMIN, $from );

		return array(
			'show'      => array_key_exists( $show, self::statuses() ) || in_array( $show, array( self::NONE, self::EVERY ), true ) ? $show : self::APPROVED,
			'find'      => self::asked( self::ARG_FIND, $from ),
			'account'   => array_key_exists( $account, self::account_choices() ) ? $account : '',
			'agreement' => array_key_exists( $agreement, self::agreement_choices() ) ? $agreement : '',
			'admin'     => array_key_exists( $admin, self::administrators() ) ? $admin : '',
		);
	}

	/**
	 * One argument, as text.
	 *
	 * @param string     $name Its name.
	 * @param array|null $from The fields posted; null reads the address.
	 * @return string
	 */
	private static function asked( string $name, ?array $from = null ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		$from = null === $from ? $_GET : $from;

		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? trim( sanitize_text_field( wp_unslash( (string) $from[ $name ] ) ) ) : '';
	}

	/**
	 * The list's sort, page and rows.
	 *
	 * @param int        $user_id Whose rows per page are read and kept; 0 keeps nothing.
	 * @param array|null $from    The fields posted; null reads the address.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id, ?array $from = null ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sort_names() ), 'company', 'asc', $from, $user_id );
	}

	/**
	 * The list's address with some choices; what it opens with is left out.
	 *
	 * @param array<string, string> $chosen    Any of `choices()`.
	 * @param array                 $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( array $chosen, array $list_args = array() ): string {
		$chosen += array_fill_keys( array( 'show', 'find', 'account', 'agreement', 'admin' ), '' );

		return WPCPM_List_State::address(
			(string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
			array(
				self::ARG_SHOW      => self::APPROVED === $chosen['show'] ? '' : $chosen['show'],
				self::ARG_FIND      => $chosen['find'],
				self::ARG_ACCOUNT   => $chosen['account'],
				self::ARG_AGREEMENT => $chosen['agreement'],
				self::ARG_ADMIN     => $chosen['admin'],
			) + $list_args
		);
	}

	/**
	 * The list's address, for another place to link to.
	 *
	 * @param array<string, string> $choices Any of `show`, `find`, `account`, `agreement` and `admin`.
	 * @return string Not escaped.
	 */
	public static function list_url( array $choices = array() ): string {
		return self::address( $choices );
	}

	/**
	 * The list's address from the choices a form carried, for the answer to a press.
	 *
	 * @param array $from The fields posted, whose nonce the caller has checked.
	 * @return string Not escaped.
	 */
	public static function address_from( array $from ): string {
		return self::address( self::choices( $from ), WPCPM_List_State::args( self::list_state( 0, $from ) ) );
	}

	/**
	 * The keys of every company the choices a form carried leave, on every page, in the list's order.
	 *
	 * @param array $from The fields posted, whose nonce the caller has checked.
	 * @return string[]
	 */
	public static function keys( array $from ): array {
		return array_column( self::ordered( self::picked( self::choices( $from ) ), self::list_state( 0, $from ) ), 'key' );
	}

	/*
	 * The order
	 * --------------------------------------------------------------------
	 */

	/**
	 * The sorts, with their names and what each compares.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function sort_names(): array {
		return array(
			'company'       => array( __( 'Company', 'wpcredits-program-manager' ), 'text' ),
			'status'        => array( __( 'Status', 'wpcredits-program-manager' ), 'ready' ),
			'account'       => array( __( 'Account', 'wpcredits-program-manager' ), 'text' ),
			'administrator' => array( __( 'Administrator', 'wpcredits-program-manager' ), 'text' ),
			'missing'       => array( __( 'Missing', 'wpcredits-program-manager' ), 'number' ),
			self::INVITED   => array( __( 'Invitation sent', 'wpcredits-program-manager' ), 'date' ),
		);
	}

	/**
	 * Some companies in the order asked. One with nothing to compare comes last both ways.
	 *
	 * @param array[] $picked The companies, by name.
	 * @param array   $state  `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $picked, array $state ): array {
		$order = array_flip( array_keys( self::statuses() ) );

		return WPCPM_List_State::order(
			$picked,
			$state,
			array(
				'company'       => static function ( array $one ) {
					return $one['fold'];
				},
				'status'        => static function ( array $one ) use ( $order ) {
					return $order[ $one['show'] ] ?? null;
				},
				'account'       => static function ( array $one ) {
					return array() === $one['accounts'] ? null : self::fold( (string) $one['accounts'][0]->display_name );
				},
				'administrator' => static function ( array $one ) {
					return '' === $one['admin'] ? null : self::fold( $one['admin_name'] );
				},
				'missing'       => static function ( array $one ) {
					return null === $one['gaps'] ? null : count( $one['gaps'] );
				},
				self::INVITED   => static function ( array $one ) {
					return $one['invited'] > 0 ? $one['invited'] : null;
				},
			)
		);
	}

	/*
	 * The page over the list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the title, how many are Approved and how many of them have no account, and Add a sponsor.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( string $page_name ): void {
		$approved = 0;
		$without  = 0;

		foreach ( self::read()['companies'] as $company ) {
			if ( ! $company['test'] && self::APPROVED === $company['show'] ) {
				++$approved;
				$without += array() === $company['accounts'] ? 1 : 0;
			}
		}

		$add = WPCPM_UI::button(
			array(
				'label' => __( 'Add a sponsor', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( self::ARG_ADD => 1 ) ),
				'side'  => 'front',
			)
		);

		/* translators: 1: how many companies are Approved, 2: how many of them have no account. */
		$lede = sprintf( _n( '%1$s Approved company; %2$s with no account.', '%1$s Approved companies; %2$s of them have no account.', $approved, 'wpcredits-program-manager' ), number_format_i18n( $approved ), number_format_i18n( $without ) );

		$lede  = esc_html( $lede );
		$waits = class_exists( 'WPCPM_Sponsor_Application' ) ? (int) WPCPM_Sponsor_Application::pending_count() : 0;

		if ( $waits > 0 ) {
			/* translators: %s: how many sponsor applications wait for a decision. */
			$lede .= ' <a href="' . esc_url( (string) WPCPM_Administrators_Dashboard::card_url( 'sponsor-applications' ) ) . '">' . esc_html( sprintf( _n( '%s application waits for you.', '%s applications wait for you.', $waits, 'wpcredits-program-manager' ), number_format_i18n( $waits ) ) ) . '</a>';
		}

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'All sponsors', 'wpcredits-program-manager' ) );
		printf( '<p class="wpcpm-head__lede">%s</p>', wp_kses( $lede, array( 'a' => array( 'href' => array() ) ) ) );
		echo '</div><div class="wpcpm-head__actions">' . $add . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
	}

	/**
	 * What the queue of invitations did or is doing, while the list is about invitations or some still go out.
	 *
	 * @param array<string, string> $chosen `choices()`.
	 * @param string                $here   The list's address.
	 */
	private static function render_mail( array $chosen, string $here ): void {
		WPCPM_Invites::said( self::CHANNEL );

		if ( ! in_array( $chosen['account'], array( 'never', 'sent' ), true ) && empty( WPCPM_Mail::invite_progress()['running'] ) ) {
			return;
		}

		$latest = self::address(
			array(
				'show'    => self::EVERY,
				'account' => 'sent',
			),
			array(
				self::PREFIX . '_sort' => self::INVITED,
				self::PREFIX . '_dir'  => 'desc',
			)
		);

		WPCPM_Invites::run( self::CHANNEL, __( 'Anyone it left out is still under Never invited, or can be sent another from Invited.', 'wpcredits-program-manager' ), $latest, $here );
	}

	/**
	 * The filter's tabs, in their order, each with its name: the statuses, none, and All.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array_map( array( self::class, 'status_label' ), self::statuses() ) + array(
			self::NONE  => self::status_label( '' ),
			self::EVERY => __( 'All', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The bar: each status with its count, and under it the fields, all in one form.
	 *
	 * @param array<string, string> $chosen `choices()`.
	 * @param array[]               $fields `fields()`.
	 * @param array                 $state  `list_state()`.
	 */
	private static function render_bar( array $chosen, array $fields, array $state ): void {
		$counts = self::counts();
		$items  = array();
		// Another status keeps the search, the fields and the sort, and starts at its first page.
		$kept = WPCPM_List_State::args( $state, array( 'page' => 1 ) );

		foreach ( self::tabs() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::address( array( 'show' => $key ) + $chosen, $kept ),
				'current' => $chosen['show'] === $key,
			);
		}

		$filter  = WPCPM_UI::filter(
			array(
				'label' => __( 'Status', 'wpcredits-program-manager' ),
				'items' => $items,
			)
		);
		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-sponsors-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sort_names(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $chosen['show'] ) );
		echo '<div class="wpcpm-ui-bar">' . $filter . '</div>' . WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The fields that narrow the list, side by side and always in view.
	 *
	 * @param array<string, string> $chosen `choices()`.
	 * @return array[] As `WPCPM_UI::narrow()` takes them.
	 */
	private static function fields( array $chosen ): array {
		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-sponsors-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a company', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $chosen['find'],
				'attrs' => array( 'placeholder' => __( 'Company, person or email', 'wpcredits-program-manager' ) ),
			),
			array(
				'key'     => 'account',
				'id'      => 'wpcpm-sponsors-account',
				'name'    => self::ARG_ACCOUNT,
				'label'   => __( 'Account', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => __( 'Any', 'wpcredits-program-manager' ) ) + self::account_choices(),
				'value'   => $chosen['account'],
			),
			array(
				'key'     => 'agreement',
				'id'      => 'wpcpm-sponsors-agreement',
				'name'    => self::ARG_AGREEMENT,
				'label'   => __( 'Agreement', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => __( 'Any', 'wpcredits-program-manager' ) ) + self::agreement_choices(),
				'value'   => $chosen['agreement'],
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-sponsors-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => __( 'Anyone', 'wpcredits-program-manager' ) ) + self::administrators(),
				'value'   => $chosen['admin'],
			),
		);
	}

	/**
	 * The choices of the Account field.
	 *
	 * @return array<string, string>
	 */
	private static function account_choices(): array {
		return array(
			self::NONE => __( 'No account', 'wpcredits-program-manager' ),
			'never'    => __( 'Never invited', 'wpcredits-program-manager' ),
			'sent'     => __( 'Invited', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The choices of the Agreement field, in the words the rows use.
	 *
	 * @return array<string, string>
	 */
	private static function agreement_choices(): array {
		return array(
			self::NONE => __( 'None', 'wpcredits-program-manager' ),
			'waiting'  => __( 'Waiting for review', 'wpcredits-program-manager' ),
			'force'    => __( 'In force', 'wpcredits-program-manager' ),
			'ended'    => __( 'Ended', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The choices of the Administrator field: the reader first, then the other Administrators and whoever a company still
	 * names, by name, then nobody.
	 *
	 * @return array<int|string, string> By account ID.
	 */
	private static function administrators(): array {
		$me    = get_current_user_id();
		$names = array();

		foreach ( WPCPM_Institution_Assignment::choices() as $id => $name ) {
			$names[ (int) $id ] = (string) $name;
		}

		foreach ( self::read()['companies'] as $company ) {
			if ( '' !== $company['admin'] && ! isset( $names[ $company['admin'] ] ) ) {
				$names[ $company['admin'] ] = $company['admin_name'];
			}
		}

		unset( $names[ $me ] );
		uasort(
			$names,
			static function ( string $a, string $b ): int {
				return strcmp( self::fold( $a ), self::fold( $b ) );
			}
		);

		return array( $me => __( 'You', 'wpcredits-program-manager' ) ) + $names + array( self::NONE => __( 'Nobody', 'wpcredits-program-manager' ) );
	}

	/**
	 * How many companies the list holds, the test ones apart, since no count has them.
	 *
	 * @param array[] $picked The companies of every page.
	 * @return string
	 */
	private static function how_many( array $picked ): string {
		$tests = count( array_filter( array_column( $picked, 'test' ) ) );
		$real  = count( $picked ) - $tests;
		/* translators: %s: how many companies. */
		$companies = sprintf( _n( '%s company', '%s companies', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );

		if ( 0 === $tests ) {
			return $companies;
		}

		/* translators: %s: how many test companies. */
		$marked = sprintf( _n( '%s test company', '%s test companies', $tests, 'wpcredits-program-manager' ), number_format_i18n( $tests ) );

		/* translators: 1: how many companies, as "10 companies", 2: how many test companies, as "1 test company". */
		return 0 === $real ? $marked : sprintf( __( '%1$s and %2$s', 'wpcredits-program-manager' ), $companies, $marked );
	}

	/*
	 * The table
	 * --------------------------------------------------------------------
	 */

	/**
	 * The companies of one page, with the bar of what can be done for several over them.
	 *
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param array    $state   `list_state()`.
	 * @param callable $address The list's address for some list arguments, not escaped.
	 * @param array[]  $picked  The companies of every page.
	 * @param array    $chosen  `choices()`.
	 */
	private static function render_list( array $page, array $state, callable $address, array $picked, array $chosen ): void {
		$list = self::read();

		if ( array() === $picked ) {
			if ( array() === $list['companies'] ) {
				echo WPCPM_UI::list_empty( __( 'No sponsors yet. Press Add a sponsor, or approve an application on Overview.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

				return;
			}

			// The status is a choice too, and the list opens with one: a search that finds nothing says who is left out by it.
			$every = array( 'show' => self::EVERY ) + $chosen;
			$more  = self::EVERY === $chosen['show'] ? array() : WPCPM_UI::wider( count( self::picked( $every ) ), self::tabs()[ self::EVERY ], self::address( $every ) );

			echo WPCPM_UI::none_found( __( 'No company matches.', 'wpcredits-program-manager' ), self::fields( $chosen ), self::tabs()[ $chosen['show'] ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		$columns = self::columns();
		$cans    = self::cans( $page['rows'] );
		$on      = array_flip( WPCPM_Sponsors_Bulk_View::chosen( array_keys( $cans ), array_column( $picked, 'key' ) ) );
		$out     = WPCPM_UI::table_open( WPCPM_List_State::columns( array_values( $columns ), $state, $address ), array( 'caption' => __( 'Sponsors', 'wpcredits-program-manager' ) ) );

		foreach ( $page['rows'] as $one ) {
			$box  = WPCPM_Sponsors_Bulk_View::box( $one['key'], $one['name'], $cans[ $one['key'] ], isset( $on[ $one['key'] ] ) );
			$link = '<a href="' . esc_url( WPCPM_Sponsor_Record_View::url( $one['key'] ) ) . '">' . WPCPM_UI::breakable( $one['name'] ) . '</a>' . ( $one['test'] ? ' ' . self::test_mark() : '' );

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns['company'], WPCPM_UI::pick_cell( $box, $link ) )
				. WPCPM_UI::cell( $columns['status'], self::status_tag( $one['state'] ) )
				. self::account_cell( $columns['account'], $one, $list['facts'] )
				. self::agreement_cell( $columns['agreement'], $one )
				. ( '' === $one['admin']
					? WPCPM_UI::cell( $columns['administrator'], esc_html__( 'Nobody', 'wpcredits-program-manager' ), 'empty' )
					: WPCPM_UI::cell( $columns['administrator'], WPCPM_UI::breakable( $one['admin_name'] ) ) )
				. self::missing_cell( $columns['missing'], $one['gaps'] )
				. WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Sponsors, pages', 'wpcredits-program-manager' ), $state, $page, $address );

		$elsewhere = array_filter(
			$picked,
			static function ( array $one ) use ( $on, $cans ): bool {
				return isset( $on[ $one['key'] ] ) && ! isset( $cans[ $one['key'] ] );
			}
		);

		$bar = WPCPM_Sponsors_Bulk_View::bar( $cans, count( array_intersect_key( $cans, $on ) ), self::cans( $elsewhere ), $address( WPCPM_List_State::args( $state ) ), count( $picked ), (int) $page['pages'] );

		echo WPCPM_Sponsors_Bulk_View::around( $bar, $out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in WPCPM_Sponsors_Bulk_View.
	}

	/**
	 * The table's columns, by key.
	 *
	 * @return array[]
	 */
	private static function columns(): array {
		return array(
			'company'       => array(
				'key'    => 'company',
				'label'  => __( 'Company', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
				'sorts'  => 'company',
			),
			'status'        => array(
				'key'   => 'status',
				'label' => __( 'Status', 'wpcredits-program-manager' ),
				'kind'  => 'short',
				'joins' => true,
				'sorts' => 'status',
			),
			'account'       => array(
				'key'   => 'account',
				'label' => __( 'Account', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'sorts' => 'account',
			),
			'agreement'     => array(
				'key'   => 'agreement',
				'label' => __( 'Agreement', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			'administrator' => array(
				'key'   => 'administrator',
				'label' => __( 'Administrator', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'sorts' => 'administrator',
			),
			'missing'       => array(
				'key'   => 'missing',
				'label' => __( 'Missing', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'sorts' => 'missing',
			),
		);
	}

	/**
	 * What each of some companies can be selected for.
	 *
	 * @param array[] $rows The companies.
	 * @return array<string, string[]> By key.
	 */
	private static function cans( array $rows ): array {
		$facts = self::read()['facts'];
		$out   = array();

		foreach ( $rows as $one ) {
			$out[ $one['key'] ] = WPCPM_Sponsors_Bulk::can( $one, $facts );
		}

		return $out;
	}

	/**
	 * A company's status, as a tag.
	 *
	 * @param string $status The status as the record holds it.
	 * @return string Escaped markup.
	 */
	public static function status_tag( string $status ): string {
		$tones = array(
			'Approved'  => 'green',
			'In review' => 'blue',
			'Paused'    => 'amber',
		);

		return WPCPM_UI::tag( self::status_label( $status ), $tones[ $status ] ?? '' );
	}

	/**
	 * The mark of a test company.
	 *
	 * @return string Escaped markup.
	 */
	public static function test_mark(): string {
		return WPCPM_UI::tag( _x( 'Test', 'the mark beside a test company', 'wpcredits-program-manager' ), '', __( 'A test company, whose name starts with TEST: listed here and left out of every count.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Who acts for a company and whether they were invited, or why nobody does.
	 *
	 * @param array   $column The column.
	 * @param array   $one    The company.
	 * @param array[] $facts  The accounts' invitations, by ID.
	 * @return string Escaped markup.
	 */
	private static function account_cell( array $column, array $one, array $facts ): string {
		if ( array() === $one['accounts'] ) {
			return WPCPM_UI::cell( $column, esc_html__( 'No account', 'wpcredits-program-manager' ) . WPCPM_UI::cell_sub( self::why_none( $one ) ), 'empty' );
		}

		$out = '';

		foreach ( array_slice( $one['accounts'], 0, self::NAMED ) as $user ) {
			$out .= '<div>' . WPCPM_UI::breakable( (string) $user->display_name ) . WPCPM_UI::cell_sub( self::invitation( $facts[ (int) $user->ID ] ?? array() ) ) . '</div>';
		}

		$more = count( $one['accounts'] ) - self::NAMED;

		if ( $more > 0 ) {
			/* translators: %s: how many more accounts act for the company. */
			$out .= '<div>' . esc_html( sprintf( _n( 'and %s more', 'and %s more', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) ) ) . '</div>';
		}

		return WPCPM_UI::cell( $column, $out );
	}

	/**
	 * Why a company has no account, in a few words; the page to check says what to do about it.
	 *
	 * @param array $one The company.
	 * @return string
	 */
	private static function why_none( array $one ): string {
		$words = array(
			''                                      => __( 'Can be created now', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::BARRED_STATUS      => __( 'Only when Approved', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::BARRED_ADDRESS     => __( 'No contact email that can be used', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::BARRED_ADMIN       => __( 'The contact email is an Administrator\'s', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::BARRED_STUDENT     => __( 'The contact email is a student\'s', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::BARRED_INSTITUTION => __( 'The contact email is used for an institution', 'wpcredits-program-manager' ),
		);

		/* translators: %s: a company's name. */
		return $words[ $one['barred'] ] ?? sprintf( __( 'The contact email is used for %s', 'wpcredits-program-manager' ), $one['other'] );
	}

	/**
	 * Where an account's invitation stands.
	 *
	 * @param array $fact One of `WPCPM_Invites::facts()`.
	 * @return string
	 */
	private static function invitation( array $fact ): string {
		if ( ! empty( $fact['waits'] ) ) {
			return __( 'Invitation waiting to be sent', 'wpcredits-program-manager' );
		}

		if ( ! empty( $fact['held'] ) ) {
			return __( 'Invitation on hold: open the company to check the account', 'wpcredits-program-manager' );
		}

		$day = WPCPM_Dates::day( $fact['invited'] ?? 0 );

		/* translators: %s: a day. */
		return '' !== $day ? sprintf( __( 'Invited %s', 'wpcredits-program-manager' ), $day ) : __( 'Never invited', 'wpcredits-program-manager' );
	}

	/**
	 * Where a company's agreement stands, in the words of the Agreement field.
	 *
	 * @param array $column The column.
	 * @param array $one    The company.
	 * @return string Escaped markup.
	 */
	private static function agreement_cell( array $column, array $one ): string {
		$words = self::agreement_choices();
		$which = $one['papers'][0];
		$state = $one['paper']['state'];
		$sub   = '';

		if ( isset( $one['papers'][1] ) ) {
			$sub = __( 'A new document waits for review', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE === $state ) {
			$sub = __( 'Signed copy on file', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Sponsor_Agreement::SUMMARY_RETURNED === $state ) {
			$sub = __( 'The last document was returned', 'wpcredits-program-manager' );
		} elseif ( 'force' === $which && '' !== (string) $one['paper']['accepted_at'] ) {
			/* translators: %s: a day. */
			$sub = sprintf( __( 'Since %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( (string) $one['paper']['accepted_at'] ) );
		}

		return WPCPM_UI::cell( $column, esc_html( $words[ $which ] ) . ( '' === $sub ? '' : WPCPM_UI::cell_sub( $sub ) ), self::NONE === $which ? 'empty' : '' );
	}

	/**
	 * What a company's record misses.
	 *
	 * @param array         $column The column.
	 * @param string[]|null $gaps   `gaps()`.
	 * @return string Escaped markup.
	 */
	private static function missing_cell( array $column, ?array $gaps ): string {
		if ( null === $gaps ) {
			return WPCPM_UI::cell( $column, esc_html__( 'Not needed now', 'wpcredits-program-manager' ), 'empty' );
		}

		if ( array() === $gaps ) {
			return WPCPM_UI::cell( $column, esc_html__( 'Nothing', 'wpcredits-program-manager' ), 'empty' );
		}

		$words = implode( ', ', $gaps );
		$words = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $words, 0, 1 ) ) . mb_substr( $words, 1 ) : ucfirst( $words );

		return WPCPM_UI::cell( $column, esc_html( $words ) );
	}

	/*
	 * Under the list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The accounts with the Sponsor role that act for no company, only while there is one.
	 */
	private static function render_loose_accounts(): void {
		$loose = array();

		foreach ( get_users( array( 'role' => WPCPM_Roles::ROLE_SPONSOR ) ) as $user ) {
			if ( '' === WPCPM_Sponsor_Members::sponsor_of( $user ) && ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_ADMIN ) ) {
				$loose[] = $user;
			}
		}

		if ( array() === $loose ) {
			return;
		}

		$n = count( $loose );
		/* translators: 1: how many accounts, 2: their names and usernames, with commas. */
		$words = sprintf( _n( '%1$s account has the Sponsor role and acts for no company: %2$s. To let it act for a company, open the company and attach it there.', '%1$s accounts have the Sponsor role and act for no company: %2$s. To let one act for a company, open the company and attach it there.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), self::people( $loose ) );

		echo WPCPM_UI::intro( $words ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
	}

	/**
	 * The accounts locked for the rest of the day, and when that ends, only while there is one.
	 */
	private static function render_locked(): void {
		$locked = WPCPM_Sponsor_Roster::locked_today();

		if ( array() === $locked ) {
			return;
		}

		$n = count( $locked );
		/* translators: 1: how many accounts, 2: their names and usernames, with commas, 3: a day and a time. */
		$words = sprintf( _n( '%1$s account is locked for the rest of today: %2$s. It asked for more changes than one day allows. The lock lifts by itself on %3$s.', '%1$s accounts are locked for the rest of today: %2$s. Each asked for more changes than one day allows. The lock lifts by itself on %3$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), self::people( $locked ), WPCPM_Dates::moment( WPCPM_Ceiling::resets_at( DAY_IN_SECONDS ) ) );

		echo WPCPM_UI::intro( $words ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
	}

	/**
	 * Some accounts, each by name and username.
	 *
	 * @param WP_User[] $users The accounts.
	 * @return string
	 */
	private static function people( array $users ): string {
		return implode(
			', ',
			array_map(
				static function ( WP_User $user ): string {
					/* translators: 1: a person's name, 2: their username. */
					return sprintf( __( '%1$s (%2$s)', 'wpcredits-program-manager' ), $user->display_name, $user->user_login );
				},
				array_values( $users )
			)
		);
	}

	/**
	 * The listing for the handbook, as HTML to copy, only while Sponsor tiers is on.
	 */
	private static function render_listing(): void {
		if ( ! class_exists( 'WPCPM_Sponsors_Listing' ) || ! WPCPM_Sponsor_Tiers::live() ) {
			return;
		}

		// The dashboard loads the script only for the cards that copy something.
		if ( ! wp_script_is( 'wpcpm-copy', 'registered' ) ) {
			wp_register_script( 'wpcpm-copy', WPCPM_PLUGIN_URL . 'assets/js/copy.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-copy' );

		WPCPM_Dashboard_Card::open(
			array(
				'key'           => 'sponsors-listing',
				'title'         => __( 'Listing for the handbook', 'wpcredits-program-manager' ),
				'open'          => false,
				'prefix'        => 'wpcpm-',
				'id_on'         => 'section',
				'section_class' => 'wpcpm-administrator__card',
				'details_class' => 'wpcpm-administrator__disclosure',
			)
		);

		echo WPCPM_UI::intro( __( 'The sponsors as the Partners page lists them, in alphabetical order, as plain HTML with the logos\' public addresses. Press Copy, then paste it into the handbook or the WordPress Foundation\'s page.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( array() === WPCPM_Sponsors_Index::approved() ) {
			echo WPCPM_UI::note( __( 'No Approved sponsor yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::note().
		}

		$html = WPCPM_UI::field(
			array(
				'type'  => 'textarea',
				'id'    => 'wpcpm-sponsors-listing-html',
				'name'  => 'wpcpm_sponsors_listing_html',
				'label' => __( 'HTML', 'wpcredits-program-manager' ),
				'rows'  => 12,
				'value' => WPCPM_Sponsors_Listing::plain(),
				'attrs' => array( 'readonly' => 'readonly' ),
			)
		);

		$copy = WPCPM_UI::button(
			array(
				'label' => __( 'Copy', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'type'  => 'button',
				'data'  => array(
					'wpcpm-copy'        => '#wpcpm-sponsors-listing-html',
					'wpcpm-copied'      => __( 'Copied.', 'wpcredits-program-manager' ),
					'wpcpm-select-hint' => __( 'Selected. Copy it with your keyboard.', 'wpcredits-program-manager' ),
				),
			)
		);

		echo $html . WPCPM_UI::actions( array( $copy, '<span class="wpcpm-copy__status" role="status" aria-live="polite"></span>' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field() and WPCPM_UI::button().

		WPCPM_Dashboard_Card::close();
	}
}
