<?php
/**
 * The Accounts view of the Administrator Dashboard's Institutions.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators give schools their accounts and invite the people, at `?wpcpm_view=institution-accounts`: what
 * the wp-admin Institutions screen's Accounts tab held.
 *
 * **The list** shows one of four sets, each with its count: the Confirmed schools with no account (the one it opens with,
 * the ones ready for one on top), the accounts never invited, the schools whose contact has no account, and every account.
 * Under the filter, Find, the Administrator, the country and, for every account, its state; then one table a page at a
 * time, and the whole list as a CSV file. The counts are the whole program's, whatever is chosen, and hold no test school;
 * a list shows one, marked, and says it apart. No email address is printed, here or in the file.
 *
 * **A row names what to do next.** A school that is ready gets its account here; one that is held back says why and leads
 * to where that is put right on its own page. A person is sent an invitation, or another one. Several rows are selected
 * and sent for together, after a question, since an email cannot be recalled. A press comes back to the list as it stood
 * (`back()`) with its outcome in a flash channel of the view's own.
 *
 * The rules stay where they were: who may be given an account and what a press for several refuses is
 * `WPCPM_Institutions::provision_one()` and `provision_ticked()`; who may be invited, and when again, is the mail's.
 *
 * Everything is read once a request. The view is there only once the site keeps the record of institutions.
 */
final class WPCPM_Institution_Accounts_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'institution-accounts';

	/** The set shown, one of `SHOW`. */
	const ARG_SHOW = 'wpcpm_accounts_show';

	/** Find: words a school's name holds, or a person's name, username or address. */
	const ARG_FIND = 'wpcpm_accounts_find';

	/** Narrow to an Administrator's schools, by their user ID; `none` for the ones assigned to nobody. */
	const ARG_ADMIN = 'wpcpm_accounts_admin';

	/** Narrow to a country, by its name; `none` for the schools with none recorded. */
	const ARG_COUNTRY = 'wpcpm_accounts_country';

	/** Narrow every account to a state, one of `STATES`. */
	const ARG_STATE = 'wpcpm_accounts_state';

	/** Draw every row of the page selected: what Select all does with scripts off. */
	const ARG_ALL = 'wpcpm_accounts_all';

	/** The list's prefix in the address: its sort, its direction, its page and its rows a page (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_accounts';

	/** The action that sends the list as a CSV file, and the action of its nonce. */
	const ACTION_CSV = 'wpcpm_accounts_csv';

	/** The action that creates one school's account, or several schools', and the action of its nonce. */
	const ACTION_CREATE = 'wpcpm_accounts_create';

	/** The action that sends one invitation, or several, and the action of its nonce. */
	const ACTION_INVITE = 'wpcpm_accounts_invite';

	/** The posted field of one school, by its record. */
	const FIELD_SCHOOL = 'school';

	/** The address the question named, posted with a school: a yes is for that address alone. */
	const FIELD_TO = 'wpcpm_account_to';

	/** The posted field of the schools selected. */
	const FIELD_SCHOOLS = 'wpcpm_schools';

	/** The shape of a school's record ID, as `FIELD_SCHOOLS` posts it. */
	private const SCHOOL_KEY = WPCPM_Airtable::RECORD_ID_PATTERN;

	/** The posted field of one person, by their user ID. */
	const FIELD_PERSON = 'person';

	/** The posted field of the people selected. */
	const FIELD_PEOPLE = 'wpcpm_people';

	/** The flash channel of the view's outcomes. */
	const FLASH = 'wpcpm_institution_accounts';

	/** The bar over the rows that can be selected. */
	const BAR = 'wpcpm-accounts-bar';

	/** What a field is asked with for the schools that have no value. */
	const NONE = 'none';

	/** Confirmed schools with no account. */
	const MISSING = 'missing';

	/** Accounts never sent an invitation. */
	const NEVER = 'never';

	/** Schools with accounts, their contact's not among them. */
	const CONTACT = 'contact';

	/** Every account. */
	const EVERY = 'all';

	/** The sets, in the filter's order; the first is the one the view opens with. */
	const SHOW = array( self::MISSING, self::NEVER, self::CONTACT, self::EVERY );

	/** What every account is narrowed to by its state. */
	const STATES = array( 'active', 'locked', 'ended' );

	/**
	 * Every set's rows, read once for the request.
	 *
	 * @var array<string, array[]>|null
	 */
	private static $rows = null;

	/**
	 * Hook the presses and the CSV.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
		add_action( 'admin_post_' . self::ACTION_CREATE, array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_' . self::ACTION_INVITE, array( __CLASS__, 'handle_invite' ) );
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
	 * Draw the view.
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

		$show    = self::show();
		$find    = self::asked( self::ARG_FIND );
		$narrow  = self::narrowed( $show );
		$state   = self::list_state( $show, get_current_user_id() );
		$rows    = self::ordered( self::picked( $show, $find, $narrow ), $state );
		$page    = WPCPM_List_State::slice( $rows, $state );
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$link    = static function ( array $list_args ) use ( $show, $find, $narrow ): string {
			return self::address( $show, $find, $narrow, $list_args );
		};
		$without = static function ( string $key ) use ( $show, $find, $narrow, $first ): string {
			return 'find' === $key ? self::address( $show, '', $narrow, $first ) : self::address( $show, $find, array_merge( $narrow, array( $key => '' ) ), $first );
		};
		$fields  = self::fields( $show, $find, $narrow );
		$whole   = '' === $find . implode( '', $narrow );
		$here    = $link( WPCPM_List_State::args( $state ) );

		self::render_head( (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		self::render_outcome();
		self::render_run();
		self::render_bar( $show, $find, $narrow, $fields, $state );
		echo WPCPM_UI::chosen( $fields, $without, self::address( $show, '', array_fill_keys( array_keys( $narrow ), '' ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() === $rows ) {
			$other = self::is_people( $show ) ? __( 'No account matches.', 'wpcredits-program-manager' ) : __( 'No school matches.', 'wpcredits-program-manager' );

			echo WPCPM_UI::list_empty( $whole ? self::nothing( $show ) : $other ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		echo WPCPM_UI::list_head( self::count_words( $show, $rows ), self::file_form( $show, $find, $narrow, $state, $page ), self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in file_form().
		self::render_list( $page['rows'], $show, $state, $page, $link, $here );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every set's rows, read once for the request.
	 *
	 * A row holds `key` (the school's record ID, or ''), `one` (the school as Partnerships holds it, or null when it is in
	 * the site's list no more or the account acts for none). A school's row adds `reason` (why it has no account yet, ''
	 * when it is ready) or `accounts` (how many it has). An account's row adds `user`, `level` ('' when it acts for no
	 * school), `since` and `invited` (Unix times, 0 for none), `state` ('active', 'ended' or ''), `locked`, `waits` (its
	 * invitation is in the queue) and `held` (its invitation waits for an Administrator to check the account).
	 *
	 * @return array<string, array[]>
	 */
	private static function read(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}

		self::$rows = array_fill_keys( self::SHOW, array() );
		$schools    = WPCPM_Institution_Talks_View::facts();
		$held       = array();

		foreach ( WPCPM_Institutions::provision_worklist() as $row ) {
			self::$rows[ self::MISSING ][] = array(
				'key'    => (string) $row['id'],
				'one'    => $schools[ (string) $row['id'] ] ?? null,
				'reason' => (string) $row['reason'],
			);
		}

		foreach ( self::people( $schools ) as $row ) {
			self::$rows[ self::EVERY ][] = $row;

			if ( $row['invited'] < 1 && 'ended' !== $row['state'] ) {
				self::$rows[ self::NEVER ][] = $row;
			}

			if ( 'active' === $row['state'] && null !== $row['one'] ) {
				$held[ $row['key'] ][] = strtolower( trim( (string) $row['user']->user_email ) );
			}
		}

		foreach ( $held as $key => $addresses ) {
			$contact = strtolower( trim( (string) ( $schools[ $key ]['contact_email'] ?? '' ) ) );

			if ( '' !== $contact && ! in_array( $contact, $addresses, true ) ) {
				self::$rows[ self::CONTACT ][] = array(
					'key'      => (string) $key,
					'one'      => $schools[ $key ],
					'accounts' => count( $addresses ),
				);
			}
		}

		return self::$rows;
	}

	/**
	 * Every institution account, as a row of `read()`: whoever has the role, and whoever a school removed, who has lost
	 * it (`WPCPM_Institution_Members::detach()`).
	 *
	 * @param array[] $schools The schools' facts, by record ID.
	 * @return array[]
	 */
	private static function people( array $schools ): array {
		$out    = array();
		$locked = array_fill_keys( array_map( 'intval', array_column( WPCPM_Institution_Roster::locked_today(), 'ID' ) ), true );
		$queue  = array_fill_keys( array_map( 'intval', WPCPM_Mail::queue() ), true );
		$users  = get_users(
			array(
				'role'    => WPCPM_Roles::ROLE_INSTITUTION,
				'number'  => -1,
				'orderby' => 'ID',
			)
		);
		$former = get_users(
			array(
				'number'       => -1,
				'orderby'      => 'ID',
				'meta_key'     => WPCPM_Institution_Members::META_RECORD_ID_WAS,
				'meta_compare' => 'EXISTS',
			)
		);
		$users  = array_column( array_merge( $users, $former ), null, 'ID' );

		foreach ( $users as $user ) {
			$id     = (int) $user->ID;
			$record = trim( (string) get_user_meta( $id, WPCPM_Institution_Members::META_RECORD_ID, true ) );
			$was    = trim( (string) get_user_meta( $id, WPCPM_Institution_Members::META_RECORD_ID_WAS, true ) );
			$since  = get_user_meta( $id, WPCPM_Institution_Members::META_MEMBERSHIP, true );
			$state  = '';

			if ( '1' === (string) get_user_meta( $id, WPCPM_Institution_Members::META_ACTIVE, true ) ) {
				$state = 'active';
			} elseif ( metadata_exists( 'user', $id, WPCPM_Institution_Members::META_ACTIVE ) || ( '' === $record && '' !== $was ) ) {
				$state = 'ended';
			}

			$key   = '' !== $record ? $record : $was;
			$out[] = array(
				'key'     => $key,
				'one'     => $schools[ $key ] ?? null,
				'user'    => $user,
				'level'   => 'active' === $state ? (string) WPCPM_Institution_People::level_label( WPCPM_Institution_Members::level_of( $user ) ) : '',
				'since'   => is_array( $since ) ? (int) ( $since['since'] ?? 0 ) : 0,
				'invited' => self::invited( $id ),
				'state'   => $state,
				'locked'  => isset( $locked[ $id ] ),
				'waits'   => isset( $queue[ $id ] ),
				'held'    => (bool) WPCPM_Mail::is_held( $id ),
			);
		}

		return $out;
	}

	/**
	 * When an account was last sent an invitation, whichever audience's it was: an account has one password.
	 *
	 * @param int $id The account.
	 * @return int A Unix time; 0 for never.
	 */
	private static function invited( int $id ): int {
		$last = 0;

		foreach ( WPCPM_Mail::STAMPS as $key ) {
			$last = max( $last, (int) get_user_meta( $id, $key, true ) );
		}

		return $last;
	}

	/**
	 * Whether a set's rows are people; else they are schools.
	 *
	 * @param string $show One of `SHOW`.
	 * @return bool
	 */
	private static function is_people( string $show ): bool {
		return in_array( $show, array( self::NEVER, self::EVERY ), true );
	}

	/**
	 * Whether a row is a test school's, which the lists show and no figure holds.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_test( array $row ): bool {
		return WPCPM_Institution_Talks_View::is_test( array( 'key' => $row['key'] ) );
	}

	/**
	 * How many each set holds: none of a test school, whatever the reader chose.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		return array_map(
			static function ( array $rows ): int {
				return count( $rows ) - count( array_filter( $rows, array( __CLASS__, 'is_test' ) ) );
			},
			self::read()
		);
	}

	/**
	 * The rows of a set that the choices leave, by the school's name and then the person's. The Administrator and the
	 * country narrow the schools as they do in Partnerships (`WPCPM_Institution_Talks_View::rows()`), and so does Find for
	 * a set of schools; for people it looks in their name, username and address too, and never prints the address.
	 *
	 * @param string   $show   One of `SHOW`.
	 * @param string   $find   Words to find, or ''.
	 * @param string[] $narrow `admin`, `country` and `state`, each '' for none.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find, array $narrow ): array {
		$held   = self::read()[ $show ];
		$people = self::is_people( $show );
		$ones   = array_column( array_filter( $held, array( __CLASS__, 'is_known' ) ), 'one', 'key' );
		$kept   = WPCPM_Institution_Talks_View::rows(
			$ones,
			WPCPM_Institution_Talks_View::ALL,
			0,
			$people ? '' : $find,
			array(
				'admin'   => $narrow['admin'],
				'country' => $narrow['country'],
			)
		);
		$kept   = array_fill_keys( array_map( 'strval', array_column( $kept, 'key' ) ), true );
		$lost   = in_array( $narrow['admin'], array( '', self::NONE ), true ) && in_array( $narrow['country'], array( '', self::NONE ), true ) && ( $people || '' === $find );
		$words  = self::fold( $find );
		$out    = array_values(
			array_filter(
				$held,
				static function ( array $row ) use ( $kept, $lost, $people, $words, $narrow ): bool {
					if ( ! ( self::is_known( $row ) ? isset( $kept[ $row['key'] ] ) : $lost ) ) {
						return false;
					}

					return ! $people || ( self::in_state( $row, $narrow['state'] ) && ( '' === $words || self::holds( $row, $words ) ) );
				}
			)
		);

		usort(
			$out,
			static function ( array $a, array $b ) use ( $people ): int {
				$by = strcmp( self::fold( self::name_of( $a ) ), self::fold( self::name_of( $b ) ) );

				if ( 0 === $by && $people ) {
					$by = strcmp( self::fold( (string) $a['user']->display_name ), self::fold( (string) $b['user']->display_name ) );
				}

				return 0 !== $by ? $by : strcmp( $a['key'], $b['key'] );
			}
		);

		return $out;
	}

	/**
	 * Whether an account is in a state.
	 *
	 * @param array  $row   An account's row.
	 * @param string $state One of `STATES`, or '' for any.
	 * @return bool
	 */
	private static function in_state( array $row, string $state ): bool {
		return '' === $state || ( 'locked' === $state ? $row['locked'] : $row['state'] === $state );
	}

	/**
	 * Whether a person's name, username, address or school holds some words.
	 *
	 * @param array  $row   An account's row.
	 * @param string $words The words, folded.
	 * @return bool
	 */
	private static function holds( array $row, string $words ): bool {
		$user = $row['user'];

		foreach ( array( $user->display_name, $user->user_login, $user->user_email, self::is_known( $row ) ? self::name_of( $row ) : '' ) as $text ) {
			if ( false !== strpos( self::fold( (string) $text ), $words ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a row's school is in the site's list of institutions.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_known( array $row ): bool {
		return is_array( $row['one'] );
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
		$order = array_flip( array_keys( self::reasons() ) );
		$time  = static function ( string $field ): callable {
			return static function ( array $row ) use ( $field ) {
				return $row[ $field ] > 0 ? $row[ $field ] : null;
			};
		};

		return WPCPM_List_State::order(
			$rows,
			$state,
			array(
				'school'   => static function ( array $row ) {
					return self::is_known( $row ) ? self::fold( self::name_of( $row ) ) : null;
				},
				'account'  => static function ( array $row ) use ( $order ) {
					return $order[ $row['reason'] ] ?? count( $order );
				},
				'accounts' => static function ( array $row ) {
					return (int) $row['accounts'];
				},
				'person'   => static function ( array $row ) {
					return self::fold( (string) $row['user']->display_name );
				},
				'since'    => $time( 'since' ),
				'invited'  => $time( 'invited' ),
			)
		);
	}

	/**
	 * A school's name; its record ID when it has none, and words for one that is in the site's list no more.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function name_of( array $row ): string {
		if ( ! self::is_known( $row ) ) {
			return '' === $row['key'] ? __( 'No school', 'wpcredits-program-manager' ) : __( 'Not in the site\'s list of institutions', 'wpcredits-program-manager' );
		}

		$name = trim( (string) $row['one']['name'] );

		return '' !== $name ? $name : $row['key'];
	}

	/**
	 * A school's name as a cell prints it: a link to its people, and the mark of a test school.
	 *
	 * @param array $row A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function school_cell( array $row ): string {
		$name = WPCPM_UI::breakable( self::name_of( $row ) );
		$href = self::is_known( $row ) ? (string) WPCPM_Institutions_Dashboard::card_url( 'people', $row['key'] ) : '';
		$mark = self::is_known( $row ) ? WPCPM_Test_Institutions::mark( trim( (string) $row['one']['name'] ), WPCPM_Test_Institutions::MARK_DASHBOARD ) : '';

		return ( '' !== $href ? '<a href="' . esc_url( $href ) . '">' . $name . '</a>' : $name ) . $mark;
	}

	/**
	 * Who looks after a school, by name; '' for nobody.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function administrator( array $row ): string {
		return self::is_known( $row ) ? (string) WPCPM_Institution_Assignment::label( WPCPM_Institution_Talks_View::assignee_of( $row['one'] ) ) : '';
	}

	/**
	 * The name of a school's contact; '' when none is recorded.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function contact_of( array $row ): string {
		return self::is_known( $row ) ? trim( (string) ( $row['one']['contact_person'] ?? '' ) ) : '';
	}

	/**
	 * Whether a school can be given its account, and if not why, in the order the list opens with. What an Administrator
	 * can do about each is `action()`'s.
	 *
	 * @return array<string, string> A reason of `WPCPM_Institutions_Sync`, '' for none => a few words, read under Account.
	 */
	private static function reasons(): array {
		return array(
			''                                           => __( 'Can be created', 'wpcredits-program-manager' ),
			WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT  => __( 'No agreement recorded', 'wpcredits-program-manager' ),
			WPCPM_Institutions_Sync::BLOCK_NO_EMAIL      => __( 'No contact email', 'wpcredits-program-manager' ),
			WPCPM_Institutions_Sync::BLOCK_FORMER_MEMBER => __( 'Had an account before', 'wpcredits-program-manager' ),
			WPCPM_Institutions_Sync::BLOCK_CONFLICT      => __( 'Email already in use', 'wpcredits-program-manager' ),
		);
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
	 * @param array|null $from The request it is read from: the address when null, or a press's fields.
	 * @return string
	 */
	private static function show( ?array $from = null ): string {
		$asked = self::asked( self::ARG_SHOW, $from );

		return in_array( $asked, self::SHOW, true ) ? $asked : self::MISSING;
	}

	/**
	 * One of the list's choices: a view to read, which changes nothing.
	 *
	 * @param string     $name The argument.
	 * @param array|null $from The request it is read from: the address when null, or a press's fields.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name, ?array $from = null ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		$from = $from ?? $_GET;

		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? trim( sanitize_text_field( wp_unslash( (string) $from[ $name ] ) ) ) : '';
	}

	/**
	 * The narrowing asked for. A state narrows every account alone.
	 *
	 * @param string     $show The set shown.
	 * @param array|null $from As `asked()`.
	 * @return string[] `admin`, `country` and `state`, each '' for none asked.
	 */
	private static function narrowed( string $show, ?array $from = null ): array {
		$state = self::asked( self::ARG_STATE, $from );

		return array(
			'admin'   => self::asked( self::ARG_ADMIN, $from ),
			'country' => self::asked( self::ARG_COUNTRY, $from ),
			'state'   => self::EVERY === $show && in_array( $state, self::STATES, true ) ? $state : '',
		);
	}

	/**
	 * What a set sorts by, each with its heading and what it holds.
	 *
	 * @param string $show The set.
	 * @return array[] A sort's key => the column's name, then what `WPCPM_UI::sort_by()` words it as.
	 */
	private static function sorts( string $show ): array {
		$school = array( 'school' => array( __( 'School', 'wpcredits-program-manager' ), 'text' ) );

		if ( self::MISSING === $show ) {
			return $school + array( 'account' => array( __( 'Account', 'wpcredits-program-manager' ), 'ready' ) );
		}

		if ( self::CONTACT === $show ) {
			return $school + array( 'accounts' => array( __( 'Accounts', 'wpcredits-program-manager' ), 'number' ) );
		}

		$out = array( 'person' => array( __( 'Name', 'wpcredits-program-manager' ), 'text' ) ) + $school + array( 'since' => array( __( 'Member since', 'wpcredits-program-manager' ), 'date' ) );

		return self::EVERY === $show ? $out + array( 'invited' => array( __( 'Invitation sent', 'wpcredits-program-manager' ), 'date' ) ) : $out;
	}

	/**
	 * What the list is sorted by, its page and its rows a page. The schools with no account open with the ones ready for
	 * one, the accounts never invited with the one that has waited longest, and the two others by the school's name.
	 *
	 * @param string     $show    The set shown.
	 * @param int        $user_id The reader whose rows a page are read and kept; 0 for nobody (the file, a press).
	 * @param array|null $from    As `asked()`.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( string $show, int $user_id, ?array $from = null ): array {
		$opens = array(
			self::MISSING => 'account',
			self::NEVER   => 'since',
			self::CONTACT => 'school',
			self::EVERY   => 'school',
		)[ $show ];

		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts( $show ) ), $opens, 'asc', $from, $user_id );
	}

	/**
	 * The address of the list with a reader's choices, in one order everywhere: the set (left out when it is the first),
	 * the search, the narrowing, then the sort, the page and the rows.
	 *
	 * @param string   $show      The set shown.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`.
	 * @param array    $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, array $narrow, array $list_args = array() ): string {
		return WPCPM_List_State::address(
			(string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
			array(
				self::ARG_SHOW    => self::MISSING === $show ? '' : $show,
				self::ARG_FIND    => $find,
				self::ARG_ADMIN   => $narrow['admin'],
				self::ARG_COUNTRY => $narrow['country'],
				self::ARG_STATE   => $narrow['state'],
			) + $list_args
		);
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * Create one school's account, or the accounts of the schools selected, and come back to the list.
	 *
	 * In this order: the nonce, the capability, the mode, that anything was selected, the question, then the act. The
	 * rules of who may be given one are the module's (`WPCPM_Institutions`), read again there.
	 */
	public static function handle_create(): void {
		check_admin_referer( self::ACTION_CREATE );
		self::may_or_stop();

		$one = WPCPM_Request::posted_text( self::FIELD_SCHOOL );

		if ( '' !== $one ) {
			$name = self::school_named( $one );
			$to   = self::address_of( $one );

			// The page can be older than the school's record: the email goes where the reader was told, or nowhere.
			if ( WPCPM_Request::posted_verbatim( self::FIELD_TO ) !== $to ) {
				/* translators: %s: a school's name. "Create account" is the button beside it. */
				self::back( 'error', sprintf( __( 'Nothing was created: the contact email of %s is not the one you confirmed. Press Create account again to see it.', 'wpcredits-program-manager' ), $name ) );
			}

			self::ask( self::ACTION_CREATE, self::create_question( $name, $to ), __( 'Create account', 'wpcredits-program-manager' ) );

			list( $status, $detail ) = WPCPM_Institutions::provision_one( $one );

			self::back( ...self::created_words( $status, (array) $detail, $name ) );
		}

		$ids = WPCPM_Request::posted_list( self::FIELD_SCHOOLS, self::SCHOOL_KEY );

		if ( array() === $ids ) {
			self::back( 'error', __( 'Select at least one school first.', 'wpcredits-program-manager' ) );
		}

		self::ask( self::ACTION_CREATE, self::create_question(), __( 'Create accounts', 'wpcredits-program-manager' ) );

		list( $status, $detail ) = WPCPM_Institutions::provision_ticked( $ids );

		self::back( ...self::created_words( $status, (array) $detail ) );
	}

	/**
	 * Send one person an invitation, or queue one for everybody selected, and come back to the list. One is sent at once
	 * and asks nothing, as on every list of the site; several ask first. In All accounts the bar sends second invitations
	 * and elsewhere first ones, as each list's own bar says.
	 */
	public static function handle_invite(): void {
		check_admin_referer( self::ACTION_INVITE );
		self::may_or_stop();

		$one = WPCPM_Request::posted_id( self::FIELD_PERSON );

		if ( $one > 0 ) {
			$status = (string) WPCPM_Mail::invite_outcome( WPCPM_Institutions_Sync::send_invite( $one ) );
			$user   = get_user_by( 'id', $one );
			$said   = WPCPM_Mail::invite_notices()[ $status ] ?? array( 'error', WPCPM_Mail::invite_failed_message() );

			self::back( (string) $said[0], 'invited' === $status && $user instanceof WP_User ? WPCPM_Mail::invited_sentence( $user->display_name ) : (string) $said[1] );
		}

		$ids = array_map( 'intval', WPCPM_Request::posted_list( self::FIELD_PEOPLE, '/^[1-9][0-9]{0,18}\z/' ) );

		if ( array() === $ids ) {
			self::back( 'error', __( 'Select at least one account first.', 'wpcredits-program-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked at the top of the handler.
		$again = self::EVERY === self::show( $_POST );

		self::ask( self::ACTION_INVITE, self::invite_question( $again ), self::invite_button( $again ) );
		wpcpm_load_accounts_tables();

		list( $status, $detail ) = WPCPM_Institutions_Table::queue_ticked( $ids, $again );

		if ( 'invites-busy' === $status ) {
			self::back( 'info', __( 'The queue was busy for a moment and nothing was queued. Press the button again.', 'wpcredits-program-manager' ) );
		}

		self::back( 'invites-queued' === $status ? 'success' : 'info', (string) WPCPM_Accounts_Table::selected_sentence( (array) $detail ) );
	}

	/**
	 * Stop a press of a reader who may not manage the program, or while the site does not keep the record.
	 */
	private static function may_or_stop(): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! self::shown() ) {
			wp_die( esc_html__( 'Accounts are managed here only once the site keeps the record of institutions.', 'wpcredits-program-manager' ), 403 );
		}
	}

	/**
	 * Ask a press's question on a page of its own when the browser did not (scripts off).
	 *
	 * @param string $nonce    The nonce's action.
	 * @param string $question The question.
	 * @param string $button   The act, as its button names it.
	 */
	private static function ask( string $nonce, string $question, string $button ): void {
		WPCPM_Request::ask_first(
			array(
				'question'     => $question,
				'button'       => $button,
				'nonce_action' => $nonce,
				'back'         => self::list_from_press(),
			)
		);
	}

	/**
	 * The address a school's account is created with, from the row `WPCPM_Institutions_Sync::provision()` reads; '' for
	 * none.
	 *
	 * @param string $record The school.
	 * @return string
	 */
	private static function address_of( string $record ): string {
		return trim( (string) ( WPCPM_Institutions_Index::row( $record )['contact_email'] ?? '' ) );
	}

	/**
	 * The question before an account is created.
	 *
	 * @param string $name  The school's name; '' for the schools selected.
	 * @param string $email Where its email goes: the contact's address on the school's record. The list prints no
	 *                      address, so the question is where an Administrator can check it.
	 * @return string
	 */
	private static function create_question( string $name = '', string $email = '' ): string {
		if ( '' === $name ) {
			return __( 'Create an account for every selected school? Each contact gets an email with a link to set a password, and an email cannot be recalled.', 'wpcredits-program-manager' );
		}

		if ( '' === $email ) {
			/* translators: %s: a school's name. */
			return sprintf( __( 'Create an account for %s? Its contact gets an email with a link to set a password, and an email cannot be recalled.', 'wpcredits-program-manager' ), $name );
		}

		/* translators: 1: a school's name, 2: an email address. */
		return sprintf( __( 'Create an account for %1$s? An email with a link to set a password goes to %2$s, and cannot be recalled.', 'wpcredits-program-manager' ), $name, $email );
	}

	/**
	 * The question before several invitations are sent.
	 *
	 * @param bool $again Whether they are second ones.
	 * @return string
	 */
	private static function invite_question( bool $again ): string {
		return $again
			? __( 'Send every selected person a new invitation? The link in their earlier one stops working, and an email cannot be recalled.', 'wpcredits-program-manager' )
			: __( 'Send an invitation to every selected person? An email cannot be recalled.', 'wpcredits-program-manager' );
	}

	/**
	 * What the bar's button for several invitations says.
	 *
	 * @param bool $again Whether they are second ones.
	 * @return string
	 */
	private static function invite_button( bool $again ): string {
		return $again ? __( 'Resend invites', 'wpcredits-program-manager' ) : __( 'Send invites', 'wpcredits-program-manager' );
	}

	/**
	 * The list a press was made on, as it stood: built from the choices its form carried, never from an address.
	 *
	 * @return string Not escaped.
	 */
	private static function list_from_press(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The handler has checked its nonce; each choice is cleaned in asked() and WPCPM_List_State::read().
		$from = (array) $_POST;
		$show = self::show( $from );

		return self::address( $show, self::asked( self::ARG_FIND, $from ), self::narrowed( $show, $from ), WPCPM_List_State::args( self::list_state( $show, 0, $from ) ) );
	}

	/**
	 * Leave a press's outcome for the reader, and go back to the list.
	 *
	 * @param string $tone 'success', 'info', 'warning' or 'error'.
	 * @param string $text What happened.
	 */
	private static function back( string $tone, string $text ): void {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'tone' => $tone,
				'text' => $text,
			)
		);
		wp_safe_redirect( self::list_from_press() );
		exit;
	}

	/**
	 * What came of a press that creates accounts, in words.
	 *
	 * @param string $status The module's outcome.
	 * @param array  $detail Its detail: `created`, `held`, and the names `already`, `names` (refused) and `failed`, each
	 *                       with how many more there are.
	 * @param string $name   The school's name when the press was for one; '' for several.
	 * @return string[] The tone, then the words.
	 */
	private static function created_words( string $status, array $detail, string $name = '' ): array {
		$created = (int) ( $detail['created'] ?? 0 );
		$held    = (int) ( $detail['held'] ?? 0 );
		$out     = array();

		if ( 'provision-blocked' === $status ) {
			return array( 'error', __( 'Nothing was created: a Confirmed school has no agreement recorded. Record it, or create one account at a time.', 'wpcredits-program-manager' ) );
		}

		if ( 'provision-none' === $status ) {
			return array( 'info', __( 'There was nothing to create.', 'wpcredits-program-manager' ) );
		}

		if ( '' !== $name ) {
			if ( 'provisioned' === $status ) {
				/* translators: %s: a school's name. */
				return array( 'success', sprintf( __( 'An account was created for %s, and its invitation is queued.', 'wpcredits-program-manager' ), $name ) );
			}

			if ( 'provision-already' === $status ) {
				/* translators: %s: a school's name. */
				return array( 'info', sprintf( __( '%s already has an account.', 'wpcredits-program-manager' ), $name ) );
			}

			if ( 'provision-refused' === $status ) {
				/* translators: %s: a school's name. "Account" is a column of the list under the message. */
				return array( 'error', sprintf( __( '%s cannot be given an account yet. The Account column says what is missing.', 'wpcredits-program-manager' ), $name ) );
			}
		}

		if ( 'provision-refused' === $status ) {
			return array( 'error', __( 'That school cannot be given an account yet. The Account column says what is missing.', 'wpcredits-program-manager' ) );
		}

		if ( $created > 0 ) {
			/* translators: %s: how many accounts were created. */
			$out[] = sprintf( _n( '%s account was created, with an invitation queued.', '%s accounts were created, each with an invitation queued.', $created, 'wpcredits-program-manager' ), number_format_i18n( $created ) );
		}

		if ( $held > 0 ) {
			/* translators: 1: the most accounts one press creates, 2: how many selected schools were left for the next press. */
			$out[] = sprintf( _n( 'One press creates at most %1$s; %2$s selected school is still listed here.', 'One press creates at most %1$s; %2$s selected schools are still listed here.', $held, 'wpcredits-program-manager' ), number_format_i18n( WPCPM_Institutions::PROVISION_LIMIT ), number_format_i18n( $held ) );
		}

		list( $had, $n ) = self::names_in( $detail, 'already', 'already_more' );

		if ( $n > 0 ) {
			/* translators: %s: the schools that already had an account, comma-separated. */
			$out[] = sprintf( _n( '%s already had an account.', 'These already had an account: %s.', $n, 'wpcredits-program-manager' ), $had );
		}

		list( $refused, $n ) = self::names_in( $detail, 'names', 'more' );

		if ( $n > 0 ) {
			/* translators: %s: the schools, comma-separated. "Account" is a column of the list under the message. */
			$out[] = sprintf( __( 'These could not be given an account: %s. The Account column says what is missing.', 'wpcredits-program-manager' ), $refused );
		}

		list( $failed, $n ) = self::names_in( $detail, 'failed', 'failed_more' );

		if ( $n > 0 ) {
			/* translators: %s: the schools, each with why its account could not be created, comma-separated. */
			$out[] = sprintf( _n( 'This could not be created: %s.', 'These could not be created: %s.', $n, 'wpcredits-program-manager' ), $failed );
		}

		$tone = array(
			'provisioned'       => 'success',
			'provision-already' => 'info',
		)[ $status ] ?? 'error';

		return array( $tone, array() === $out ? __( 'There was nothing to create.', 'wpcredits-program-manager' ) : implode( ' ', $out ) );
	}

	/**
	 * The names an outcome holds, in a sentence's words, and how many there are in all.
	 *
	 * @param array  $detail The outcome's detail.
	 * @param string $key    Where the names are.
	 * @param string $more   Where it says how many more there are.
	 * @return array{0: string, 1: int}
	 */
	private static function names_in( array $detail, string $key, string $more ): array {
		$names = array_map( 'strval', (array) ( $detail[ $key ] ?? array() ) );
		$rest  = array() === $names ? 0 : (int) ( $detail[ $more ] ?? 0 );
		$all   = count( $names ) + $rest;

		if ( $rest > 0 ) {
			/* translators: %s: how many more names there are. */
			$names[] = sprintf( _n( 'and %s more', 'and %s more', $rest, 'wpcredits-program-manager' ), number_format_i18n( $rest ) );
		}

		return array( implode( ', ', $names ), $all );
	}

	/**
	 * A school's name by its record; the record itself when the site's list holds none.
	 *
	 * @param string $record The record.
	 * @return string
	 */
	private static function school_named( string $record ): string {
		$one = WPCPM_Institution_Talks_View::facts()[ $record ] ?? null;

		return self::name_of(
			array(
				'key' => $record,
				'one' => $one,
			)
		);
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list as a CSV file: the rows the address's choices leave, in its order, every page.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );
		self::may_or_stop();

		$body = WPCPM_Institution_Export::csv( self::asked_matrix() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="institution-accounts-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; escaping it as HTML would corrupt every cell holding an ampersand or a quotation mark.
		echo $body;
		exit;
	}

	/**
	 * The file's cells for the address's choices: the headings, then a row for each school or person. No email address;
	 * what is not recorded is an empty cell; a test school says it is one.
	 *
	 * @return array[] Rows of cells.
	 */
	private static function asked_matrix(): array {
		$show   = self::show();
		$people = self::is_people( $show );
		$rows   = self::ordered( self::picked( $show, self::asked( self::ARG_FIND ), self::narrowed( $show ) ), self::list_state( $show, 0 ) );
		$school = array( __( 'School', 'wpcredits-program-manager' ), __( 'Country', 'wpcredits-program-manager' ), __( 'Administrator', 'wpcredits-program-manager' ) );
		$heads  = $people
			? array_merge( array( __( 'Name', 'wpcredits-program-manager' ), __( 'Username', 'wpcredits-program-manager' ) ), $school, array( __( 'Acts as', 'wpcredits-program-manager' ), __( 'Member since', 'wpcredits-program-manager' ), __( 'Invitation sent', 'wpcredits-program-manager' ), __( 'State', 'wpcredits-program-manager' ) ) )
			: array_merge( $school, array( __( 'Contact', 'wpcredits-program-manager' ), self::MISSING === $show ? __( 'Account', 'wpcredits-program-manager' ) : __( 'Accounts', 'wpcredits-program-manager' ) ) );
		$day    = static function ( int $time ): string {
			return $time > 0 ? (string) wp_date( 'Y-m-d', $time ) : '';
		};
		$out    = array( $heads );

		foreach ( $rows as $row ) {
			$name  = self::name_of( $row );
			$cells = array(
				self::is_test( $row ) ? WPCPM_Test_Institutions::labeled( $name ) : $name,
				self::is_known( $row ) ? trim( (string) $row['one']['country_name'] ) : '',
				self::administrator( $row ),
			);

			if ( $people ) {
				$out[] = array_merge( array( (string) $row['user']->display_name, (string) $row['user']->user_login ), $cells, array( $row['level'], $day( $row['since'] ), $day( $row['invited'] ), self::state_words( $row ) ) );
			} else {
				$out[] = array_merge( $cells, array( self::contact_of( $row ), self::MISSING === $show ? self::reason( $row['reason'] ) : (string) $row['accounts'] ) );
			}
		}

		return $out;
	}

	/**
	 * An account's state in words, for the file.
	 *
	 * @param array $row An account's row.
	 * @return string '' for an account that never acted for a school.
	 */
	private static function state_words( array $row ): string {
		$words = array(
			'active' => __( 'Active', 'wpcredits-program-manager' ),
			'ended'  => __( 'Membership ended', 'wpcredits-program-manager' ),
		)[ $row['state'] ] ?? '';

		/* translators: %s: the account's membership, "Active" or "Membership ended". */
		return $row['locked'] && '' !== $words ? sprintf( __( '%s, locked today', 'wpcredits-program-manager' ), $words ) : $words;
	}

	/**
	 * Why a school has no account yet, in a few words; the sync's own sentence for a reason `reasons()` does not hold.
	 *
	 * @param string $reason The reason, '' for ready.
	 * @return string
	 */
	private static function reason( string $reason ): string {
		return self::reasons()[ $reason ] ?? (string) WPCPM_Institutions_Sync::provision_message( $reason );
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
			self::ARG_STATE        => $narrow['state'],
			self::PREFIX . '_sort' => $state['sort'],
			self::PREFIX . '_dir'  => $state['dir'],
		) as $name => $value ) {
			$out .= '' === (string) $value ? '' : sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/*
	 * Over the list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title, and what waits: how many Confirmed schools have no account, and how
	 * many accounts were never invited.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( string $page_name ): void {
		$counts  = self::counts();
		$schools = __( 'Every Confirmed school has an account.', 'wpcredits-program-manager' );
		$people  = __( 'Everyone with an account has been invited.', 'wpcredits-program-manager' );

		if ( $counts[ self::MISSING ] > 0 ) {
			/* translators: %s: how many Confirmed schools have no account. */
			$schools = sprintf( _n( '%s Confirmed school has no account.', '%s Confirmed schools have no account.', $counts[ self::MISSING ], 'wpcredits-program-manager' ), number_format_i18n( $counts[ self::MISSING ] ) );
		}

		if ( $counts[ self::NEVER ] > 0 ) {
			/* translators: %s: how many institution accounts were never sent an invitation. */
			$people = sprintf( _n( '%s account was never invited.', '%s accounts were never invited.', $counts[ self::NEVER ], 'wpcredits-program-manager' ), number_format_i18n( $counts[ self::NEVER ] ) );
		}

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%1$s</p><p class="wpcpm-head__lede">%2$s</p>', esc_html__( 'Institution accounts', 'wpcredits-program-manager' ), esc_html( $schools . ' ' . $people ) );
		echo '</div></header>';
	}

	/**
	 * What the reader's last press did, once.
	 */
	private static function render_outcome(): void {
		$said = WPCPM_Flash::take( self::FLASH );

		// The two words of the mail's own Stop, which leaves its status alone.
		$stops = array(
			'invites-stopped'   => array( 'info', __( 'Sending stopped. Invitations already sent cannot be recalled.', 'wpcredits-program-manager' ) ),
			'invites-stop-busy' => array( 'error', __( 'The run could not be stopped this moment. Press Stop again.', 'wpcredits-program-manager' ) ),
		);

		if ( is_string( $said ) && isset( $stops[ $said ] ) ) {
			$said = array_combine( array( 'tone', 'text' ), $stops[ $said ] );
		}

		if ( is_array( $said ) && isset( $said['tone'], $said['text'] ) && '' !== (string) $said['text'] ) {
			echo WPCPM_Dashboard_Card::message( (string) $said['tone'], (string) $said['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * A run of invitations: how far it is, with a Stop, while it runs; how many it left out once it is over. Nothing for a
	 * run that sent every one, since each row says so.
	 */
	private static function render_run(): void {
		$run = WPCPM_Mail::run();

		if ( array() === $run ) {
			return;
		}

		$progress = WPCPM_Mail::invite_progress();

		if ( ! empty( $progress['running'] ) ) {
			/* translators: %d: how many are still queued. */
			$stop = sprintf( __( 'Stop and cancel the remaining %d', 'wpcredits-program-manager' ), (int) $progress['waiting'] );
			$form = self::mail_form( WPCPM_Mail::ACTION_STOP, $stop, __( 'Stop sending? Invitations already sent cannot be recalled.', 'wpcredits-program-manager' ) );
			$text = $progress['count'] . ' ' . $progress['detail'];
		} elseif ( $run['unsent'] > 0 ) {
			$form = self::mail_form( WPCPM_Mail::ACTION_DISMISS, __( 'Hide this', 'wpcredits-program-manager' ) );
			/* translators: 1: how many invitations a run sent, 2: how many it was to send. "Never invited" and "All accounts" are two lists of the page. */
			$text = sprintf( __( 'The last run of invitations is over: %1$s of %2$s were sent. Anyone it left out is still under Never invited, or can be sent another from All accounts.', 'wpcredits-program-manager' ), number_format_i18n( (int) $progress['sent'] ), number_format_i18n( (int) $progress['total'] ) );
		} else {
			return;
		}

		echo WPCPM_UI::outcome( WPCPM_UI::intro( $text ), $form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro() and in mail_form().
	}

	/**
	 * A form of the mail's own, which comes back to the page it was pressed on.
	 *
	 * @param string $action   The mail's action.
	 * @param string $button   What its button says.
	 * @param string $question What it asks first; '' for nothing.
	 * @return string Escaped markup.
	 */
	private static function mail_form( string $action, string $button, string $question = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . WPCPM_UI::nonce( $action )
			. WPCPM_UI::hidden_fields(
				'',
				array(
					'action'                => $action,
					WPCPM_Mail::FLASH_FIELD => self::FLASH,
				)
			)
			. WPCPM_UI::button(
				array(
					'label'   => $button,
					'kind'    => 'secondary',
					'side'    => 'front',
					'confirm' => $question,
				)
			) . '</form>';
	}

	/**
	 * The accounts locked out of roster changes for the rest of today, by name, over the list that holds them: the number
	 * counts none of a test school, and the names hold them, labeled.
	 *
	 * @return string Escaped markup; '' for none.
	 */
	private static function locked_line(): string {
		$names = array();
		$real  = 0;

		foreach ( self::read()[ self::EVERY ] as $row ) {
			if ( $row['locked'] ) {
				$test    = self::is_test( $row );
				$name    = (string) $row['user']->display_name;
				$names[] = $test ? WPCPM_Test_Institutions::labeled( $name ) : $name;
				$real   += $test ? 0 : 1;
			}
		}

		if ( array() === $names ) {
			return '';
		}

		/* translators: %d: how many accounts. */
		$words = sprintf( _n( '%d institution account is locked out of roster changes for the rest of today.', '%d institution accounts are locked out of roster changes for the rest of today.', $real, 'wpcredits-program-manager' ), $real );
		/* translators: %s: the accounts' names, comma-separated. */
		$words .= ' ' . sprintf( __( 'Each was refused more claims than the daily ceiling allows: %s. The institution\'s log has the row, and the lock lifts by itself tomorrow.', 'wpcredits-program-manager' ), implode( ', ', $names ) );

		return WPCPM_UI::intro( $words );
	}

	/**
	 * How many rows a list holds, in words: a test school's are said apart, since no figure of the program holds them.
	 *
	 * @param string  $show The set.
	 * @param array[] $rows Its rows.
	 * @return string As "5 schools", or "5 schools and 1 test school".
	 */
	private static function count_words( string $show, array $rows ): string {
		$tests  = count( array_filter( $rows, array( __CLASS__, 'is_test' ) ) );
		$real   = count( $rows ) - $tests;
		$people = self::is_people( $show );
		/* translators: %s: how many accounts. */
		$accounts = sprintf( _n( '%s account', '%s accounts', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );
		/* translators: %s: how many schools. */
		$schools = sprintf( _n( '%s school', '%s schools', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );

		if ( $tests < 1 ) {
			return $people ? $accounts : $schools;
		}

		if ( $people ) {
			/* translators: 1: how many, as "3 accounts", 2: how many more are a test school's, which no figure of the program counts. */
			return sprintf( _n( '%1$s and %2$s of a test school', '%1$s and %2$s of test schools', $tests, 'wpcredits-program-manager' ), $accounts, number_format_i18n( $tests ) );
		}

		/* translators: 1: how many, as "3 schools", 2: how many test schools, which no figure of the program counts. */
		return sprintf( _n( '%1$s and %2$s test school', '%1$s and %2$s test schools', $tests, 'wpcredits-program-manager' ), $schools, number_format_i18n( $tests ) );
	}

	/**
	 * What a set is for, beside its count.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function purpose( string $show ): string {
		if ( self::NEVER === $show ) {
			return __( 'These people have an account, and no email has told them.', 'wpcredits-program-manager' );
		}

		if ( self::CONTACT === $show ) {
			return __( 'The school has accounts, but the contact on record has none. Add one if the contact needs to sign in.', 'wpcredits-program-manager' );
		}

		if ( self::EVERY === $show ) {
			return __( 'To add another person to a school, open the school. A new invitation cancels the link in the earlier one.', 'wpcredits-program-manager' );
		}

		$emails = __( 'Creating an account emails the contact a link to set a password.', 'wpcredits-program-manager' );

		return WPCPM_Settings::get_value( 'institution_provision' ) ? $emails . ' ' . __( 'The site also creates these by itself, every three hours.', 'wpcredits-program-manager' ) : $emails;
	}

	/**
	 * What a set with nothing in it says.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function nothing( string $show ): string {
		return array(
			self::MISSING => __( 'Every Confirmed school has an account.', 'wpcredits-program-manager' ),
			self::NEVER   => __( 'Everyone with an account has been invited.', 'wpcredits-program-manager' ),
			self::CONTACT => __( 'At every school with accounts, the contact has one.', 'wpcredits-program-manager' ),
			self::EVERY   => __( 'No school has an account yet.', 'wpcredits-program-manager' ),
		)[ $show ];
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

		foreach ( array(
			self::MISSING => __( 'No account', 'wpcredits-program-manager' ),
			self::NEVER   => __( 'Never invited', 'wpcredits-program-manager' ),
			self::CONTACT => __( 'Contact has no account', 'wpcredits-program-manager' ),
			self::EVERY   => __( 'All accounts', 'wpcredits-program-manager' ),
		) as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				// Another set starts at its first page, sorted as it opens: the sets do not have the same columns.
				'href'    => self::address( $key, $find, array_merge( $narrow, array( 'state' => '' ) ) ),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Administrators_Dashboard::VIEW_ARG ), esc_attr( self::VIEW ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-accounts-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts( $show ),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, an Administrator, a country and, for every account, a state. The countries
	 * are the ones the set's rows hold.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( string $show, string $find, array $narrow ): array {
		$all   = array( '' => __( 'All', 'wpcredits-program-manager' ) );
		$lands = array();

		foreach ( self::read()[ $show ] as $row ) {
			$land = self::is_known( $row ) ? trim( (string) $row['one']['country_name'] ) : '';

			if ( '' !== $land ) {
				$lands[ $land ] = $land;
			}
		}

		uasort(
			$lands,
			static function ( string $a, string $b ): int {
				$by = strcmp( self::fold( $a ), self::fold( $b ) );

				return 0 !== $by ? $by : strcmp( $a, $b );
			}
		);

		$out = array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-accounts-find',
				'name'  => self::ARG_FIND,
				'label' => self::is_people( $show ) ? __( 'Find a person or a school', 'wpcredits-program-manager' ) : __( 'Find a school', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-accounts-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => WPCPM_Institution_Talks_View::administrators( $all[''], get_current_user_id() ),
				'value'   => $narrow['admin'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-accounts-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $all + $lands + array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) ),
				'value'   => $narrow['country'],
			),
		);

		if ( self::EVERY === $show ) {
			$out[] = array(
				'key'     => 'state',
				'id'      => 'wpcpm-accounts-state',
				'name'    => self::ARG_STATE,
				'label'   => __( 'State', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $all + array(
					'active' => __( 'Active', 'wpcredits-program-manager' ),
					'locked' => __( 'Locked today', 'wpcredits-program-manager' ),
					'ended'  => __( 'Membership ended', 'wpcredits-program-manager' ),
				),
				'value'   => $narrow['state'],
			);
		}

		return $out;
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The table, a school or a person a row, the bar for several over it, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param string   $show    The set shown.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 * @param string   $here    The list's address as it stands.
	 */
	private static function render_list( array $rows, string $show, array $state, array $page, callable $address, string $here ): void {
		$several = self::takes_several( $show );
		$open    = $several ? array_keys( array_filter( $rows, array( __CLASS__, self::is_people( $show ) ? ( self::EVERY === $show ? 'can_resend' : 'can_send' ) : 'is_ready' ) ) ) : array();
		$several = $several && array() !== $open;
		$most    = self::MISSING === $show ? min( count( $open ), WPCPM_Institutions::PROVISION_LIMIT ) : count( $open );
		$on      = $several && '' !== self::asked( self::ARG_ALL ) ? array_slice( $open, 0, $most ) : array();
		$over    = '';
		$columns = WPCPM_List_State::columns( self::columns( $show ), $state, $address );
		$table   = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Institution accounts', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $i => $row ) {
			$cells  = self::cells( $row, $show, $here );
			$table .= WPCPM_UI::row_open();

			if ( $several ) {
				$name           = self::is_people( $show ) ? 'person' : 'school';
				$cells[ $name ] = WPCPM_UI::pick_cell( self::box( $row, $show, in_array( $i, $on, true ), ! in_array( $i, $open, true ) ), $cells[ $name ] );
			}

			foreach ( $columns as $key => $column ) {
				$none   = 'contact' === $key ? __( 'No name recorded', 'wpcredits-program-manager' ) : __( 'Not recorded', 'wpcredits-program-manager' );
				$table .= null === $cells[ $key ] ? WPCPM_UI::cell( $column, esc_html( $none ), 'empty' ) : WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$table .= WPCPM_UI::row_close();
		}

		$table .= WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Institution accounts, pages', 'wpcredits-program-manager' ), $state, $page, $address );

		if ( self::MISSING === $show || self::EVERY === $show ) {
			$over = self::MISSING === $show ? self::gate() : self::locked_line();
		}

		if ( $several ) {
			$jump  = WPCPM_UI::pick_jump(
				array(
					'id'    => self::BAR,
					'label' => self::several_button( $show ),
				)
			);
			$over .= self::several( $show, count( $open ), $most, count( $on ), $here );
			$table = $table . $jump;
		}

		echo WPCPM_UI::picks_open() . $over . $table . WPCPM_UI::picks_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in cells() and in several().
	}

	/**
	 * Whether rows of a set are selected and acted on together. The schools with no account are not while one of them has
	 * no agreement recorded, for the press would be refused (`gate()` says so), and a contact is added one by one.
	 *
	 * @param string $show The set.
	 * @return bool
	 */
	private static function takes_several( string $show ): bool {
		return self::CONTACT !== $show && ( self::MISSING !== $show || array() === self::without_agreement() );
	}

	/**
	 * The Confirmed schools with no account that have no agreement recorded.
	 *
	 * @return array[] Rows of `read()`.
	 */
	private static function without_agreement(): array {
		return array_filter(
			self::read()[ self::MISSING ],
			static function ( array $row ): bool {
				return WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT === $row['reason'];
			}
		);
	}

	/**
	 * Why several accounts cannot be created at once, in the place of the bar that would: some schools have no agreement
	 * recorded, as their rows say, and the way to record it.
	 *
	 * @return string Escaped markup; '' when every one is recorded.
	 */
	private static function gate(): string {
		$n = count( self::without_agreement() );

		if ( $n < 1 ) {
			return '';
		}

		/* translators: %s: how many schools have no agreement recorded. */
		$words = sprintf( _n( 'To create several accounts at once, first record the agreement of the %s school that has none. Until then, create them one by one.', 'To create several accounts at once, first record the agreements of the %s schools that have none. Until then, create them one by one.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) );

		return WPCPM_UI::intro( '', '', '', esc_html( $words ) . ' <a href="' . esc_url( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Agreements_View::VIEW ) ) . '">' . esc_html__( 'Open Agreements', 'wpcredits-program-manager' ) . '</a>' );
	}

	/**
	 * The columns of a set's table.
	 *
	 * @param string $show The set.
	 * @return array[] As `WPCPM_List_State::columns()` takes them, by key.
	 */
	private static function columns( string $show ): array {
		$column = static function ( string $key, string $label, string $kind = 'text', bool $sorts = true ): array {
			return array(
				'key'   => $key,
				'label' => $label,
				'kind'  => $kind,
				'sorts' => $sorts ? $key : '',
			);
		};
		$school = $column( 'school', __( 'School', 'wpcredits-program-manager' ) );
		$last   = array( 'action' => $column( 'action', '', 'action', false ) );

		if ( self::is_people( $show ) ) {
			return array(
				'person'  => array( 'header' => 'row' ) + $column( 'person', __( 'Name', 'wpcredits-program-manager' ) ),
				'school'  => $school,
				'since'   => $column( 'since', __( 'Member since', 'wpcredits-program-manager' ), 'date' ),
				'invited' => $column( 'invited', __( 'Invitation sent', 'wpcredits-program-manager' ), 'date', self::EVERY === $show ),
			) + $last;
		}

		return array(
			'school'  => array( 'header' => 'row' ) + $school,
			'admin'   => $column( 'admin', __( 'Administrator', 'wpcredits-program-manager' ), 'text', false ),
			'contact' => $column( 'contact', __( 'Contact', 'wpcredits-program-manager' ), 'text', false ),
		) + ( self::MISSING === $show
			? array( 'account' => $column( 'account', __( 'Account', 'wpcredits-program-manager' ) ) )
			: array( 'accounts' => $column( 'accounts', __( 'Accounts', 'wpcredits-program-manager' ), 'num' ) )
		) + $last;
	}

	/**
	 * One row's cells.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $show The set shown.
	 * @param string $here The list's address as it stands, which a press comes back to.
	 * @return array<string, string|null> A column's key => escaped markup, null for a value not recorded.
	 */
	private static function cells( array $row, string $show, string $here ): array {
		if ( self::is_people( $show ) ) {
			$since = WPCPM_Dates::day( $row['since'] );

			return array(
				'person'  => self::person_cell( $row ),
				'school'  => self::school_cell( $row ) . ( '' !== $row['level'] ? WPCPM_UI::cell_sub( $row['level'] ) : '' ),
				'since'   => '' !== $since ? WPCPM_UI::whole( $since ) : null,
				'invited' => self::invited_cell( $row ),
				'action'  => self::invite_action( $row, $here ),
			);
		}

		$admin   = self::administrator( $row );
		$contact = self::contact_of( $row );
		$out     = array(
			'school'  => self::school_cell( $row ),
			'admin'   => WPCPM_UI::breakable( '' !== $admin ? $admin : __( 'Not assigned', 'wpcredits-program-manager' ) ),
			'contact' => '' !== $contact ? WPCPM_UI::breakable( $contact ) : null,
			'action'  => self::school_action( $row, $show, $here ),
		);

		return $out + ( self::MISSING === $show
			? array( 'account' => WPCPM_UI::tag( self::reason( $row['reason'] ), '' === $row['reason'] ? 'green' : 'amber', '', '' === $row['reason'] ? 'tick' : '' ) )
			: array( 'accounts' => esc_html( number_format_i18n( $row['accounts'] ) ) ) );
	}

	/**
	 * A person's name, a link to the account, with what stands out about it beside the name and the username under it.
	 *
	 * @param array $row An account's row.
	 * @return string Escaped markup.
	 */
	private static function person_cell( array $row ): string {
		$user = $row['user'];
		$href = (string) get_edit_user_link( (int) $user->ID );
		$name = WPCPM_UI::breakable( (string) $user->display_name );
		$tag  = '';

		if ( $row['locked'] ) {
			$tag = ' ' . WPCPM_UI::tag( __( 'Locked today', 'wpcredits-program-manager' ), 'amber' );
		} elseif ( 'ended' === $row['state'] ) {
			$tag = ' ' . WPCPM_UI::tag( __( 'Membership ended', 'wpcredits-program-manager' ) );
		}

		return ( '' !== $href ? '<a href="' . esc_url( $href ) . '">' . $name . '</a>' : $name ) . $tag . WPCPM_UI::cell_sub( (string) $user->user_login );
	}

	/**
	 * When a person was invited; or that they never were, that the invitation waits in the queue, or what to check first.
	 *
	 * @param array $row An account's row.
	 * @return string Escaped markup.
	 */
	private static function invited_cell( array $row ): string {
		if ( $row['waits'] ) {
			return esc_html__( 'Waiting to be sent', 'wpcredits-program-manager' );
		}

		if ( $row['held'] ) {
			return esc_html__( 'On hold', 'wpcredits-program-manager' ) . WPCPM_UI::cell_sub( __( 'Check that the account is this person\'s, then press Send invite.', 'wpcredits-program-manager' ) );
		}

		$day = WPCPM_Dates::day( $row['invited'] );

		return '' !== $day ? WPCPM_UI::whole( $day ) : esc_html__( 'Never', 'wpcredits-program-manager' );
	}

	/**
	 * What to do about a school: create its account, or go to where what holds it back is put right.
	 *
	 * @param array  $row  A school's row.
	 * @param string $show The set shown.
	 * @param string $here The list's address.
	 * @return string Escaped markup.
	 */
	private static function school_action( array $row, string $show, string $here ): string {
		if ( self::MISSING === $show && '' === $row['reason'] ) {
			$to     = self::address_of( $row['key'] );
			$fields = array(
				self::FIELD_SCHOOL => $row['key'],
				self::FIELD_TO     => $to,
			);

			return self::press( self::ACTION_CREATE, $here, $fields, __( 'Create account', 'wpcredits-program-manager' ), self::name_of( $row ), self::create_question( self::name_of( $row ), $to ) );
		}

		$to = array( __( 'Open its people', 'wpcredits-program-manager' ), 'people' );

		if ( self::CONTACT === $show ) {
			// The contact's name and address are filled in there, from the school's own record: the address says only whom.
			$to = array( __( 'Add an account', 'wpcredits-program-manager' ), 'people', WPCPM_Institution_People::ADD_ID, array( WPCPM_Institution_People::ARG_ADD => WPCPM_Institution_People::CONTACT ) );
		} elseif ( WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT === $row['reason'] ) {
			$to = array( __( 'Open the agreement', 'wpcredits-program-manager' ), 'agreement' );
		} elseif ( WPCPM_Institutions_Sync::BLOCK_NO_EMAIL === $row['reason'] ) {
			$to = array( __( 'Add the email', 'wpcredits-program-manager' ), 'details' );
		}

		$href = (string) WPCPM_Institutions_Dashboard::card_url( $to[1], $row['key'], $to[2] ?? '', $to[3] ?? array() );

		return '' === $href ? '' : WPCPM_UI::button(
			array(
				'label'   => $to[0],
				'kind'    => 'quiet',
				'href'    => $href,
				'context' => self::name_of( $row ),
				'side'    => 'front',
			)
		);
	}

	/**
	 * The invitation a person can be sent; nothing for one whose membership ended or whose invitation is in the queue.
	 *
	 * @param array  $row  An account's row.
	 * @param string $here The list's address.
	 * @return string Escaped markup.
	 */
	private static function invite_action( array $row, string $here ): string {
		if ( 'ended' === $row['state'] || $row['waits'] ) {
			return '';
		}

		return self::press(
			self::ACTION_INVITE,
			$here,
			array( self::FIELD_PERSON => (string) $row['user']->ID ),
			$row['invited'] > 0 && ! $row['held'] ? __( 'Resend invite', 'wpcredits-program-manager' ) : __( 'Send invite', 'wpcredits-program-manager' ),
			(string) $row['user']->display_name
		);
	}

	/**
	 * A row's own press: a form with one button, which comes back to the list as it stands.
	 *
	 * @param string $action   The action, and its nonce's.
	 * @param string $here     The list's address.
	 * @param array  $fields   What it posts besides.
	 * @param string $button   What the button says.
	 * @param string $context  Whom it is for, for a screen reader.
	 * @param string $question What it asks first; '' for nothing.
	 * @return string Escaped markup.
	 */
	private static function press( string $action, string $here, array $fields, string $button, string $context, string $question = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once>' . self::carried( $action, $here, $fields )
			. WPCPM_UI::button(
				array(
					'label'   => $button,
					'kind'    => 'quiet',
					'context' => $context,
					'side'    => 'front',
					'confirm' => $question,
				)
			) . '</form>';
	}

	/**
	 * What a form of the list posts: its action, its nonce, and the list's own choices, by which it comes back.
	 *
	 * @param string $action The action.
	 * @param string $here   The list's address.
	 * @param array  $fields What it posts besides.
	 * @return string Escaped markup.
	 */
	private static function carried( string $action, string $here, array $fields = array() ): string {
		return sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) ) . WPCPM_UI::nonce( $action, '_wpnonce', false ) . WPCPM_UI::hidden_fields( $here, $fields );
	}

	/*
	 * Several rows at once
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether a school can be given its account now.
	 *
	 * @param array $row A school's row.
	 * @return bool
	 */
	private static function is_ready( array $row ): bool {
		return '' === $row['reason'];
	}

	/**
	 * Whether a person can be sent a first invitation with others: one on hold is checked and sent alone.
	 *
	 * @param array $row An account's row.
	 * @return bool
	 */
	private static function can_send( array $row ): bool {
		return ! $row['waits'] && ! $row['held'];
	}

	/**
	 * Whether a person can be sent another invitation with others.
	 *
	 * @param array $row An account's row.
	 * @return bool
	 */
	private static function can_resend( array $row ): bool {
		return self::can_send( $row ) && $row['invited'] > 0 && 'ended' !== $row['state'];
	}

	/**
	 * A row's box.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $show The set shown.
	 * @param bool   $on   Whether it is selected.
	 * @param bool   $off  Whether it cannot be.
	 * @return string Escaped markup.
	 */
	private static function box( array $row, string $show, bool $on, bool $off ): string {
		$people = self::is_people( $show );

		return WPCPM_UI::pick(
			array(
				'form'  => self::BAR,
				'name'  => $people ? self::FIELD_PEOPLE : self::FIELD_SCHOOLS,
				'value' => $people ? (string) $row['user']->ID : $row['key'],
				/* translators: %s: a school's or a person's name. What a screen reader says for the box that selects it. */
				'label' => sprintf( __( 'Select %s', 'wpcredits-program-manager' ), $people ? (string) $row['user']->display_name : self::name_of( $row ) ),
				'on'    => $on,
				'off'   => $off,
			)
		);
	}

	/**
	 * What the bar's button says.
	 *
	 * @param string $show The set shown.
	 * @return string
	 */
	private static function several_button( string $show ): string {
		return self::MISSING === $show ? __( 'Create accounts', 'wpcredits-program-manager' ) : self::invite_button( self::EVERY === $show );
	}

	/**
	 * The bar over the rows that can be selected: this page's, so every one selected is in sight.
	 *
	 * @param string $show  The set shown.
	 * @param int    $total How many of the page's rows can be selected.
	 * @param int    $most  The most one press takes.
	 * @param int    $on    How many are drawn selected.
	 * @param string $here  The list's address.
	 * @return string Escaped markup.
	 */
	private static function several( string $show, int $total, int $most, int $on, string $here ): string {
		$again = self::EVERY === $show;

		if ( self::MISSING === $show ) {
			$words = array( __( 'Create several accounts at once', 'wpcredits-program-manager' ), __( 'Select the schools in the list below. One whose account cannot be created yet cannot be selected.', 'wpcredits-program-manager' ), __( 'Now press Create accounts.', 'wpcredits-program-manager' ) );
		} elseif ( $again ) {
			$words = array( __( 'Resend several invitations at once', 'wpcredits-program-manager' ), __( 'Select the people in the list below. One who was never invited is under Never invited.', 'wpcredits-program-manager' ), __( 'Now press Resend invites.', 'wpcredits-program-manager' ) );
		} else {
			$words = array( __( 'Send several invitations at once', 'wpcredits-program-manager' ), __( 'Select the people in the list below.', 'wpcredits-program-manager' ), __( 'Now press Send invites.', 'wpcredits-program-manager' ) );
		}

		return WPCPM_UI::pick_bar(
			array(
				'id'        => self::BAR,
				'action'    => admin_url( 'admin-post.php' ),
				'label'     => $words[0],
				'hint'      => $words[1],
				'next'      => $words[2],
				'hidden'    => self::carried( self::MISSING === $show ? self::ACTION_CREATE : self::ACTION_INVITE, $here ),
				'on'        => $on,
				'total'     => $total,
				'most'      => $most,
				'all'       => WPCPM_List_State::address( $here, array( self::ARG_ALL => '1' ) ) . '#' . self::BAR,
				'none'      => $here . '#' . self::BAR,
				'all_label' => $total > $most
					/* translators: 1: the most rows one press takes, 2: how many of the page's rows can be selected. */
					? sprintf( __( 'Select the first %1$s of %2$s on this page', 'wpcredits-program-manager' ), number_format_i18n( $most ), number_format_i18n( $total ) )
					/* translators: %s: how many of the page's rows can be selected, 1 or more. The same words stand for every number. */
					: sprintf( __( 'Select all %s on this page', 'wpcredits-program-manager' ), number_format_i18n( $total ) ),
				'button'    => self::several_button( $show ),
				'confirm'   => self::MISSING === $show ? self::create_question() : self::invite_question( $again ),
			)
		);
	}
}
