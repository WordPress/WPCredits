<?php
/**
 * The Partnerships view of the Administrator Dashboard (Institutions off Airtable, release 2, Task 16).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators follow every school's talks: a view of the
 * Administrator Dashboard's frame, at `?wpcpm_view=talks`, in the menu while `shown()`.
 *
 * **The view:** its head says how many follow-ups are due, once, in words, for the schools shown (Mine, the default for
 * every viewer, or All: one subtle control at the head's top right), and the oldest, with one action, Add a lead; then
 * Find, directly over what it filters; the follow-ups due (a table, oldest first, never cut, the one place due is said)
 * and the schools by stage, each stage one fold with its count in words (1.123.145): Lead to Confirmed, "No stage",
 * Revisit Later, Not Moving Forward, SPAM, any stage the site's lists do not hold and Student; last, the Add a lead fold.
 * A stage stands open while it holds a follow-up due, a school a filter found or one still selected (`stands_open()`).
 * A stage over `SHOWN` rows shows that many and one quiet "Show all N". Student is a group since 1.123.139: the wp-admin
 * Pipeline listed every school, and this is the list that took its place. A closed lead is in no group: Find finds it, in
 * all the talks.
 *
 * **Narrow the list**, four fields under Find, always in view: an Administrator (the schools their own Mine shows, over Mine and All), a
 * country, a stage and what is known of the tracks offered (1.123.165: none ticked, ticked by an Administrator, the
 * school has answered), by which an Administrator finds the schools that still have to be asked. Everything the view says of the schools shown is then of the ones left: the head's count, the
 * follow-ups due, the lists by stage, what Find found and the file. **Download as CSV** (`handle_csv()`) sends the
 * schools shown, in the view's order.
 *
 * **A lead's page** (`ARG_LEAD`): the frame's head with the lead's name as the view's title, then its Partnership card
 * (`WPCPM_Institution_Talks::render()`, without the name). A lead that became an institution links to its Partnership card.
 * The menu is the way back.
 *
 * What is due is `WPCPM_Institution_Talks::due()`'s (one list of stages, `DUE_STAGES`); the menu's count is the
 * viewer's own (`due_count()`).
 */
final class WPCPM_Institution_Talks_View {

	/** Whose schools the view shows: `mine` or `all`. */
	const ARG_WHO = 'wpcpm_talks_who';

	/** The start of every argument of the list, by which its choices are carried along. */
	private const PREFIX = 'wpcpm_talks';

	/** Find: words a school's name holds. */
	const ARG_FIND = 'wpcpm_talks_find';

	/** A lead's page. */
	const ARG_LEAD = WPCPM_Institution_Talks::ARG_LEAD;

	/** The stage group shown whole, by its slug (`slug()`). */
	const ARG_WHOLE = 'wpcpm_talks_whole';

	/** Narrow to an Administrator's schools, by their user ID; it wins over Mine and All. */
	const ARG_ADMIN = 'wpcpm_talks_admin';

	/** Narrow to a country, by its name; `none` for the schools with none recorded. */
	const ARG_COUNTRY = 'wpcpm_talks_country';

	/** Narrow to a stage, by its slug (`slug()`). */
	const ARG_STAGE = 'wpcpm_talks_stage';

	/** Narrow to what is said of the tracks offered, by a key of `WPCPM_Institution_Tracks::standing_words()`. */
	const ARG_TRACKS = 'wpcpm_talks_tracks';

	/** The action that sends the schools shown as a CSV file, and the action of its nonce. */
	const ACTION_CSV = 'wpcpm_talks_csv';

	/** What the country is asked with for the schools that have none recorded. */
	const NONE = 'none';

	/** The rows a stage group shows before its "Show all N". */
	const SHOWN = 20;

	/** Mine. */
	const MINE = 'mine';

	/** All. */
	const ALL = 'all';

	/**
	 * Every school's talks, read once for the request (Task 16 fix round 1, G2): the menu's count and the view share
	 * them. The facts are the site's, the same for every reader; who is shown is decided after, for each viewer.
	 *
	 * @var array|null
	 */
	private static $facts = null;

	/**
	 * Each school's students now, by its record, read with the first asked for (`students_now()`).
	 *
	 * @var array<string, int>|null
	 */
	private static $students = null;

	/**
	 * Each school's students on the list Students gone quiet, by its record, read with the first asked for (`quiet()`).
	 * False while the site keeps no such list.
	 *
	 * @var array<string, int>|false|null
	 */
	private static $quiet = null;

	/**
	 * What is said of each school's tracks, by its record, read with the first asked for (`tracks_of()`).
	 *
	 * @var array<string, array>|null
	 */
	private static $tracks = null;

	/**
	 * The test institutions' record IDs as a set, read once (`is_test()`).
	 *
	 * @var array<string, bool>|null
	 */
	private static $tests = null;

	/**
	 * The keys of the schools drawn selected, for one change to several (`WPCPM_Institution_Talks_Bulk_View::ticked()`).
	 *
	 * @var string[]
	 */
	private static $ticked = array();

	/**
	 * How many times the facts were read, for the suites.
	 *
	 * @var int
	 */
	private static $reads = 0;

	/**
	 * Hook the CSV's handler.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * Every school's talks, read once per request.
	 *
	 * @return array<string, array> `WPCPM_Institution_Talks::all_facts()`, each without its `program_details`.
	 */
	public static function facts() {
		if ( null === self::$facts ) {
			self::$facts = array();

			// Everything but the Program details, which only the Partnership card prints.
			foreach ( WPCPM_Institution_Talks::all_facts() as $key => $one ) {
				unset( $one['program_details'] );
				self::$facts[ $key ] = $one;
			}

			++self::$reads;
		}

		return self::$facts;
	}

	/**
	 * How many students a school has now, by its roster (WPCredits#259): the figure its own dashboard shows. Every school's
	 * is read together at the first asked for. A lead has no roster.
	 *
	 * @param array $one `facts()`.
	 * @return int|null Null for a lead.
	 */
	private static function students_now( array $one ) {
		if ( null === self::$students ) {
			self::$students = WPCPM_Roster_Index::current_counts( array_values( array_filter( array_map( 'strval', array_keys( self::facts() ) ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) ) );
		}

		return self::$students[ (string) $one['key'] ] ?? null;
	}

	/**
	 * How many of a school's students have gone quiet: as many as the page Students gone quiet shows for it, since the
	 * count is that list's own. Every school's is read together at the first asked for.
	 *
	 * @param array $one `facts()`.
	 * @return int|null Null where nobody counts them: a lead, a test school, and every school while the setting is off
	 *                  or the first night's list is not made yet.
	 */
	private static function quiet( array $one ): ?int {
		if ( null === self::$quiet ) {
			$list        = class_exists( 'WPCPM_Quiet_Students_View' ) && WPCPM_Quiet_Students_View::shown() ? WPCPM_Student_Flags::snapshot() : array( 'at' => 0 );
			self::$quiet = $list['at'] > 0 ? WPCPM_Student_Flags::by_school( $list ) : false;
		}

		if ( false === self::$quiet ) {
			return null;
		}

		return self::$quiet[ (string) $one['key'] ] ?? ( null === self::students_now( $one ) || self::is_test( $one ) ? null : 0 );
	}

	/**
	 * What is said of a school's tracks (1.123.165). Every school's is read together at the first asked for, so only a
	 * list narrowed by them and the file read any. A lead is no school yet, so nothing is said of it.
	 *
	 * @param array $one `facts()`.
	 * @return array{says: string, tracks: array<string, string>, who: string} As `WPCPM_Institution_Tracks::standings()`
	 *               gives them, each empty for a lead.
	 */
	private static function tracks_of( array $one ) {
		if ( null === self::$tracks ) {
			self::$tracks = WPCPM_Institution_Tracks::standings( array_keys( self::facts() ) );
		}

		return self::$tracks[ (string) $one['key'] ] ?? array(
			'says'   => '',
			'tracks' => array(),
			'who'    => '',
		);
	}

	/**
	 * Whether a school is a test one, which the lists show and no figure holds.
	 *
	 * @param array $one `facts()`.
	 * @return bool
	 */
	public static function is_test( array $one ) {
		if ( null === self::$tests ) {
			self::$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );
		}

		return isset( self::$tests[ (string) $one['key'] ] );
	}

	/**
	 * How many schools a list holds, in words: a test school is said apart, since no figure of the program holds it.
	 *
	 * @param array[] $rows The schools, as `facts()` gives them.
	 * @return string As "8 schools", or "7 schools and 1 test school".
	 */
	public static function count_words( array $rows ) {
		$tests = count( array_filter( $rows, array( __CLASS__, 'is_test' ) ) );
		$real  = count( $rows ) - $tests;
		/* translators: %s: how many schools. */
		$words = sprintf( _n( '%s school', '%s schools', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );

		if ( $tests < 1 ) {
			return $words;
		}

		/* translators: %s: how many test schools, which no figure of the program counts. */
		$apart = sprintf( _n( '%s test school', '%s test schools', $tests, 'wpcredits-program-manager' ), number_format_i18n( $tests ) );

		/* translators: 1: how many schools, as "7 schools", 2: how many test schools, as "1 test school". */
		return $real < 1 ? $apart : sprintf( __( '%1$s and %2$s', 'wpcredits-program-manager' ), $words, $apart );
	}

	/**
	 * How many times `facts()` read the site.
	 *
	 * @return int
	 */
	public static function reads() {
		return self::$reads;
	}

	/**
	 * Forget the facts read, so the next `facts()` reads the site again (a suite that changes the site between drawings).
	 */
	public static function forget() {
		self::$facts    = null;
		self::$students = null;
		self::$quiet    = null;
		self::$tracks   = null;
		self::$tests    = null;
	}

	/**
	 * Whether the view is the page's. The site keeps the record of institutions, so it always is.
	 *
	 * @return bool
	 */
	public static function shown() {
		return true;
	}

	/**
	 * The schools a reader is shown, oldest follow-up first, then by name. With words to find: every school whose name
	 * holds them, without regard to case or accents, at any stage, a closed lead too, whoever it is assigned to. Without:
	 * every school but a closed lead, and for `mine` only the viewer's (`is_mine()`). A narrowing holds for both: a
	 * school passes each one asked.
	 *
	 * @param array  $facts     `WPCPM_Institution_Talks::all_facts()`.
	 * @param string $who       `mine` or `all`.
	 * @param int    $viewer_id The viewer.
	 * @param string $find      Words to find, or ''.
	 * @param array  $narrow    `admin` (an Administrator's user ID: the schools their Mine shows, whatever `$who` is;
	 *                          an account that does not manage the program has none), `country` (a country's name, or
	 *                          `none`), `stage` (a stage's slug) and `tracks` (what is said of the tracks offered); each
	 *                          '' or left out for none.
	 * @return array[] The schools' facts.
	 */
	public static function rows( array $facts, $who, $viewer_id, $find, array $narrow = array() ) {
		$find    = self::fold( $find );
		$admin   = self::narrow_value( $narrow, 'admin' );
		$country = self::narrow_value( $narrow, 'country' );
		$stage   = self::narrow_value( $narrow, 'stage' );
		$tracks  = self::narrow_value( $narrow, 'tracks' );
		$holder  = self::account( $admin );
		$out     = array();

		foreach ( $facts as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['key'] ) ) {
				continue;
			}

			// A school's Program details are the Partnership card's alone: no row, due table or email holds them.
			unset( $one['program_details'] );

			if ( '' !== $admin && ! ( self::NONE === $admin ? 0 === self::assignee( $one ) : self::looked_after_by( $one, $holder ) ) ) {
				continue;
			}

			if ( '' !== $country && ( self::NONE === $country ? '' : $country ) !== trim( (string) $one['country_name'] ) ) {
				continue;
			}

			if ( '' !== $stage && self::slug( $one['stage'] ) !== $stage ) {
				continue;
			}

			if ( '' !== $tracks && self::tracks_of( $one )['says'] !== $tracks ) {
				continue;
			}

			if ( '' !== $find ) {
				if ( false !== strpos( self::fold( (string) $one['name'] ), $find ) ) {
					$out[] = $one;
				}

				continue;
			}

			if ( ! empty( $one['closed'] ) ) {
				continue;
			}

			if ( '' === $admin && self::MINE === $who && ! self::is_mine( $one, (int) $viewer_id ) ) {
				continue;
			}

			$out[] = $one;
		}

		usort( $out, array( 'WPCPM_Institution_Talks', 'by_follow_up' ) );

		return $out;
	}

	/**
	 * The menu's count: the follow-ups due of the viewer's own schools (Mine).
	 *
	 * @param int $viewer_id The viewer.
	 * @return int
	 */
	public static function due_count( $viewer_id ) {
		return count( self::due_for( $viewer_id ) );
	}

	/**
	 * The viewer's own follow-ups due (Mine), oldest first: what the menu's count counts and what the Monday email lists
	 * (Task 17), from the one rule of Mine (`is_mine()`) and the one list of what is due (`WPCPM_Institution_Talks::due()`).
	 *
	 * @param int    $viewer_id The viewer.
	 * @param string $today     The day, `Y-m-d`; '' for today in the site's time.
	 * @return array[] The schools' facts.
	 */
	public static function due_for( $viewer_id, $today = '' ) {
		return WPCPM_Institution_Talks::due( self::rows( self::facts(), self::MINE, (int) $viewer_id, '' ), '' !== (string) $today ? (string) $today : self::today() );
	}

	/**
	 * Who a school is assigned to, as the view counts it (`assignee()`): the Monday email tells a recipient's own
	 * schools from the not assigned ones in their Mine by it.
	 *
	 * @param array $facts `facts()`.
	 * @return int A user ID, 0 for nobody.
	 */
	public static function assignee_of( array $facts ) {
		return self::assignee( $facts );
	}

	/**
	 * Whether a school is one an Administrator looks after: assigned to them, or assigned to nobody in a country they
	 * look after. Choosing a person under Administrator asks this, in the talks and in the Students list, so both hold
	 * the same schools and read the same for whoever opens them.
	 *
	 * @param array $facts   `facts()`.
	 * @param int   $account The Administrator.
	 * @return bool
	 */
	public static function looked_after_by( array $facts, $account ) {
		$assigned = self::assignee( $facts );
		$holder   = $assigned > 0 ? $assigned : self::area_holder( $facts );

		return $holder > 0 && (int) $account === $holder;
	}

	/**
	 * Whose countries hold a school.
	 *
	 * @param array $facts `facts()`.
	 * @return int A user ID; 0 with no country, or one nobody looks after.
	 */
	private static function area_holder( array $facts ) {
		return '' !== (string) $facts['country'] ? (int) WPCPM_Institution_Areas::administrator_for( (string) $facts['country'] ) : 0;
	}

	/**
	 * Draw the view, or a lead's page when one is asked for.
	 *
	 * @param WP_User $viewer The Administrator reading it.
	 * @param array   $frame  What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                        `messages` (a callable that prints the page's outcomes and the card slot, after the head).
	 */
	public static function render( WP_User $viewer, array $frame = array() ) {
		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		$lead = self::asked( self::ARG_LEAD );

		if ( '' !== $lead ) {
			self::render_lead( $lead, $frame );

			return;
		}

		$who    = self::who();
		$find   = self::asked( self::ARG_FIND, true );
		$narrow = self::narrowed();
		$list   = self::address( $who, $find, $narrow );

		// The page to read before a change to several schools is saved takes the list's place.
		if ( WPCPM_Institution_Talks_Bulk_View::render_review( $list, (string) $frame['page_name'], (int) $viewer->ID ) ) {
			return;
		}

		$viewer_id = (int) $viewer->ID;
		$facts     = self::facts();
		$words     = '' !== self::fold( $find );
		$shown     = self::rows( $facts, $who, $viewer_id, $words ? $find : '', $narrow );
		$due       = WPCPM_Institution_Talks::due( $shown, self::today() );

		self::render_head( $due, $who, $find, $narrow, $viewer_id, (string) $frame['page_name'] );
		self::messages( $frame );

		// A lead deleted from its page lands here, and the view says so where it shows an outcome (X4).
		$deleted = WPCPM_Institution_Talks::take_deleted();

		if ( '' !== $deleted ) {
			echo WPCPM_Dashboard_Card::message( 'success', $deleted, 'wpcpm-talks__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}

		WPCPM_Institution_Talks_Bulk_View::render_outcome( $list );

		if ( ! $words && '' === implode( '', $narrow ) ) {
			self::render_countries();
		}

		// Find stands directly over what it filters; Add a lead is the view's last block, opened by the head's button.
		self::render_find( $who, $find, $narrow, $viewer_id );

		$rows         = $words ? $shown : self::listed( $shown );
		self::$ticked = WPCPM_Institution_Talks_Bulk_View::ticked( $rows, $viewer_id );

		self::render_line( $rows, $who, $find, $narrow, $viewer_id );

		if ( ! $words ) {
			self::render_due( $due );
		}

		// The bar stays in view over the schools it is for, and no further: this block ends with them.
		echo WPCPM_UI::picks_open(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		WPCPM_Institution_Talks_Bulk_View::render_bar( $rows, self::$ticked, $list, $viewer_id );

		if ( $words ) {
			self::render_found( $shown, $narrow, self::fields( $who, $find, $narrow, $viewer_id ) );
		} else {
			self::render_stages( $shown, $who, $narrow, $due, $viewer_id );
		}

		WPCPM_Institution_Talks_Bulk_View::render_jump( $rows );
		echo WPCPM_UI::picks_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		WPCPM_Institution_Talks_Bulk_View::render_changes( $list, $viewer_id );
		self::render_add();
	}

	/**
	 * The schools the lists draw, stage by stage in their order: the line over them counts these and the file holds
	 * these.
	 *
	 * @param array[] $rows `rows()`.
	 * @return array[]
	 */
	private static function listed( array $rows ) {
		$groups = array_column( self::by_stage( $rows ), 'rows' );

		return array() !== $groups ? array_merge( ...$groups ) : array();
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the schools shown as a CSV file: the ones the address's choices leave, in the view's order.
	 *
	 * In this order, before the talks are read: the nonce, then the capability.
	 */
	public static function handle_csv() {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$find = self::asked( self::ARG_FIND, true );
		$rows = self::rows( self::facts(), self::who(), get_current_user_id(), $find, self::narrowed() );

		// Without words to find the view draws the schools stage by stage, so the file holds them so.
		if ( '' === self::fold( $find ) ) {
			$rows = self::listed( $rows );
		}

		$body = WPCPM_Institution_Export::csv( self::matrix( $rows ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="partnerships-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; escaping it as HTML would corrupt every cell holding an ampersand or a quotation mark.
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the headings, then a row for each school. No contact, no next step and no note: the twelve columns
	 * below and nothing else. What is not recorded is an empty cell; a school with no name is named by its key, as in the
	 * lists.
	 *
	 * @param array[] $rows The schools' facts, in the order to write them.
	 * @return array[] Rows of cells.
	 */
	private static function matrix( array $rows ) {
		$out = array(
			array(
				__( 'School', 'wpcredits-program-manager' ),
				__( 'Part of', 'wpcredits-program-manager' ),
				__( 'Stage', 'wpcredits-program-manager' ),
				__( 'Country', 'wpcredits-program-manager' ),
				__( 'Administrator', 'wpcredits-program-manager' ),
				__( 'Follow up on', 'wpcredits-program-manager' ),
				__( 'Estimated students', 'wpcredits-program-manager' ),
				__( 'Students now', 'wpcredits-program-manager' ),
				__( 'Quiet students', 'wpcredits-program-manager' ),
				__( 'Privacy consent', 'wpcredits-program-manager' ),
				__( 'Tracks offered', 'wpcredits-program-manager' ),
				__( 'Who set the tracks', 'wpcredits-program-manager' ),
			),
		);

		foreach ( $rows as $one ) {
			$part  = self::part_of( $one );
			$stage = (string) $one['stage'];

			if ( ! empty( $one['closed'] ) ) {
				/* translators: %s: a stage of the talks, as "Lead". */
				$stage = sprintf( __( '%s (closed)', 'wpcredits-program-manager' ), $stage );
			}

			$now    = self::students_now( $one );
			$quiet  = self::quiet( $one );
			$tracks = self::tracks_of( $one );
			$out[]  = array(
				self::is_test( $one ) ? WPCPM_Test_Institutions::labeled( self::name_of( $one ) ) : self::name_of( $one ),
				'' !== $part ? WPCPM_Institution_Groups::label( $part ) : '',
				$stage,
				trim( (string) $one['country_name'] ),
				WPCPM_Institution_Assignment::label( self::assignee( $one ) ),
				trim( (string) $one['follow_up'] ),
				trim( (string) $one['estimated_students'] ),
				null === $now ? '' : (string) $now,
				null === $quiet ? '' : (string) $quiet,
				WPCPM_Institution_Talks::consent_words( $one ),
				implode( ', ', $tracks['tracks'] ),
				$tracks['who'],
			);
		}

		return $out;
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whose schools are shown: as asked, else Mine, for every viewer, so the head's count and the menu's agree when the
	 * view opens (Task 16 fix round 1, V2).
	 *
	 * @return string `mine` or `all`.
	 */
	private static function who() {
		$asked = self::asked( self::ARG_WHO );

		if ( in_array( $asked, array( self::MINE, self::ALL ), true ) ) {
			return $asked;
		}

		return self::MINE;
	}

	/**
	 * A GET argument, a view to read, which changes nothing.
	 *
	 * @param string $name  The argument.
	 * @param bool   $words True for words a reader typed (Find), kept as typed but trimmed; else a key.
	 * @return string
	 */
	private static function asked( $name, $words = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below, as words or as a key.
		$value = wp_unslash( (string) $_GET[ $name ] );

		if ( $words ) {
			return trim( sanitize_text_field( $value ) );
		}

		// A lead key keeps its hyphen; a key of anything else is refused by its reader.
		return trim( (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) );
	}

	/**
	 * The narrowing asked for.
	 *
	 * @return string[] `admin`, `country`, `stage` and `tracks`, each '' for none asked; a stage, or a word on the
	 *                  tracks, that its field does not offer is none asked.
	 */
	private static function narrowed() {
		$stage  = self::asked( self::ARG_STAGE );
		$tracks = self::asked( self::ARG_TRACKS );

		return array(
			'admin'   => self::asked( self::ARG_ADMIN ),
			'country' => self::asked( self::ARG_COUNTRY, true ),
			'stage'   => isset( self::stage_choices()[ $stage ] ) ? $stage : '',
			'tracks'  => isset( WPCPM_Institution_Tracks::standing_words()[ $tracks ] ) ? $tracks : '',
		);
	}

	/**
	 * One value of a narrowing: its words, trimmed; '' for none, and for a value that is no word.
	 *
	 * @param array  $narrow The narrowing given to `rows()`.
	 * @param string $name   `admin`, `country`, `stage` or `tracks`.
	 * @return string
	 */
	private static function narrow_value( array $narrow, $name ) {
		return isset( $narrow[ $name ] ) && is_scalar( $narrow[ $name ] ) ? trim( (string) $narrow[ $name ] ) : '';
	}

	/**
	 * The account an Administrator is asked by.
	 *
	 * @param string $admin What was asked, trimmed.
	 * @return int A user ID; 0 for anything that is no account managing the program.
	 */
	private static function account( $admin ) {
		$id = ctype_digit( $admin ) ? (int) $admin : 0;

		return $id > 0 && user_can( $id, WPCPM_Roles::CAP_MANAGE ) ? $id : 0;
	}

	/**
	 * The stages the lists draw, in their order: Lead to Confirmed, "No stage", Revisit Later, Not Moving Forward, SPAM,
	 * each stage the site's lists do not hold, A to Z, and last Student, whose talks are over and whose schools are still
	 * the program's.
	 *
	 * @param string[] $held The stages the schools are at.
	 * @return string[]
	 */
	private static function drawn_stages( array $held ) {
		$revisit = array( WPCPM_Institution_Talks::STAGE_REVISIT );
		$student = array( WPCPM_Institution_Talks::STAGE_STUDENT );
		$unknown = array_values( array_diff( $held, WPCPM_Institution_Talks::stages(), array( '' ) ) );
		usort( $unknown, 'strcasecmp' );

		return array_merge( self::talk_stages(), array( '' ), $revisit, array_diff( WPCPM_Institution_Talks::closed(), $revisit ), $unknown, $student );
	}

	/**
	 * Schools by the stage they are at, as the view draws them: only the stages that hold one, in `drawn_stages()`'s
	 * order.
	 *
	 * @param array[] $shown The schools, in order.
	 * @return array[] Each: `stage` and `rows`.
	 */
	private static function by_stage( array $shown ) {
		$groups = array();
		$out    = array();

		foreach ( $shown as $one ) {
			$groups[ (string) $one['stage'] ][] = $one;
		}

		foreach ( self::drawn_stages( array_map( 'strval', array_keys( $groups ) ) ) as $stage ) {
			if ( isset( $groups[ $stage ] ) ) {
				$out[] = array(
					'stage' => (string) $stage,
					'rows'  => $groups[ $stage ],
				);
			}
		}

		return $out;
	}

	/**
	 * The stages the Stage field offers: every one the lists can draw, whether or not a school is at it now.
	 *
	 * @return array<string, string> A stage's slug => its name.
	 */
	private static function stage_choices() {
		$held = array();
		$out  = array();

		foreach ( self::facts() as $one ) {
			if ( empty( $one['closed'] ) ) {
				$held[ (string) $one['stage'] ] = (string) $one['stage'];
			}
		}

		foreach ( self::drawn_stages( array_values( $held ) ) as $stage ) {
			$out[ self::slug( $stage ) ] = '' !== (string) $stage ? (string) $stage : __( 'No stage', 'wpcredits-program-manager' );
		}

		return $out;
	}

	/**
	 * The countries that hold a school in the lists, by name; not a closed lead's.
	 *
	 * @return array<string, string> A country's name => itself.
	 */
	private static function country_choices() {
		$out = array();

		foreach ( self::by_stage( self::rows( self::facts(), self::ALL, 0, '' ) ) as $group ) {
			foreach ( $group['rows'] as $one ) {
				$name = trim( (string) $one['country_name'] );

				if ( '' !== $name ) {
					$out[ $name ] = $name;
				}
			}
		}

		uasort(
			$out,
			static function ( $a, $b ) {
				$by = strcmp( self::fold( $a ), self::fold( $b ) );

				return 0 !== $by ? $by : strcmp( $a, $b );
			}
		);

		return $out;
	}

	/**
	 * Whether a school is the viewer's (Task 16 fix round 1, V3): assigned to them; or assigned to nobody (`assignee()`)
	 * and in their area; or assigned to nobody and in nobody's area (no country, or one no area holds), which is every
	 * Administrator's, so no school drops out of every Mine. The head's count and the menu's both read this.
	 *
	 * @param array $facts     `facts()`.
	 * @param int   $viewer_id The viewer.
	 * @return bool
	 */
	private static function is_mine( array $facts, $viewer_id ) {
		return self::looked_after_by( $facts, $viewer_id ) || ( 0 === self::assignee( $facts ) && 0 === self::area_holder( $facts ) );
	}

	/**
	 * Who a school is assigned to, as the view counts it: the stored account while it manages the program, else nobody (an
	 * account that no longer manages it is "Not assigned" everywhere in the view).
	 *
	 * @param array $facts `facts()`.
	 * @return int A user ID, 0 for nobody.
	 */
	private static function assignee( array $facts ) {
		$assigned = (int) $facts['assigned'];

		return $assigned > 0 && user_can( $assigned, WPCPM_Roles::CAP_MANAGE ) ? $assigned : 0;
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param mixed $text Words.
	 * @return string
	 */
	private static function fold( $text ) {
		$text = is_scalar( $text ) ? trim( (string) $text ) : '';
		$text = remove_accents( $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Today, in the site's time.
	 *
	 * @return string `Y-m-d`.
	 */
	private static function today() {
		return (string) wp_date( 'Y-m-d' );
	}

	/**
	 * The view's address with the reader's choices, and changes over them.
	 *
	 * @param array $args Arguments to set; '' removes one.
	 * @return string Not escaped.
	 */
	private static function url( array $args = array() ) {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Talks::VIEW_TALKS ), $args );
	}

	/**
	 * The view's address with a reader's choices, in one order everywhere: whose schools, the words to find, the
	 * narrowing.
	 *
	 * @param string   $who    `mine` or `all`; '' leaves it out.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @param array    $more   Arguments after them.
	 * @return string Not escaped.
	 */
	private static function address( $who, $find, array $narrow, array $more = array() ) {
		return self::url(
			array(
				self::ARG_WHO     => $who,
				self::ARG_FIND    => $find,
				self::ARG_ADMIN   => $narrow['admin'],
				self::ARG_COUNTRY => $narrow['country'],
				self::ARG_STAGE   => $narrow['stage'],
				self::ARG_TRACKS  => $narrow['tracks'],
			) + $more
		);
	}

	/**
	 * The address of a school's or a lead's page with what the reader had chosen in the list, which its way back
	 * (`way_back()`) brings again.
	 *
	 * @param string     $url  `WPCPM_Institution_Talks::url()`, or another address of that page; '' stays ''.
	 * @param array|null $from The arguments of the page it is opened from; null reads this page's own.
	 * @return string Not escaped.
	 */
	public static function with_choices( string $url, ?array $from = null ): string {
		return '' !== $url ? WPCPM_List_State::address( $url, self::carried( $from ) ) : '';
	}

	/**
	 * What the reader had chosen in the list, as the address of a page opened from it holds it.
	 *
	 * @param array|null $from The page's arguments; null reads this page's own.
	 * @return array<string, string> Argument => value.
	 */
	public static function carried( ?array $from = null ): array {
		return WPCPM_List_State::carried( self::PREFIX, $from );
	}

	/**
	 * The way back to Partnerships, over the name of a school or a lead whose page is open.
	 *
	 * @return string Escaped markup, or '' while the Administrator Dashboard has no address.
	 */
	public static function way_back(): string {
		return WPCPM_UI::way_back( __( 'Partnerships', 'wpcredits-program-manager' ), self::with_choices( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Talks::VIEW_TALKS ) ) );
	}

	/**
	 * The list's choices as a request holds them, cleaned: what a form over the list posts so its answer comes back here.
	 *
	 * @param array $request The request's arguments, unslashed.
	 * @return array<string, string> Argument => value, only those chosen.
	 */
	public static function choices_of( array $request ): array {
		$out = array();

		foreach ( array( self::ARG_WHO, self::ARG_FIND, self::ARG_ADMIN, self::ARG_COUNTRY, self::ARG_STAGE, self::ARG_TRACKS ) as $name ) {
			$value = isset( $request[ $name ] ) && is_scalar( $request[ $name ] ) ? trim( sanitize_text_field( (string) $request[ $name ] ) ) : '';

			if ( '' !== $value ) {
				$out[ $name ] = $value;
			}
		}

		return $out;
	}

	/**
	 * A stage's slug, for its anchor, `ARG_WHOLE` and `ARG_STAGE`.
	 *
	 * @param string $stage A stage, '' for none.
	 * @return string
	 */
	private static function slug( $stage ) {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $stage ) ) ), '-' );

		return '' !== $slug ? $slug : 'none';
	}

	/**
	 * Print the page's outcomes and the card slot, as the dashboard gave them.
	 *
	 * @param array $frame What `render()` was given.
	 */
	private static function messages( array $frame ) {
		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}
	}

	/*
	 * The head
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's name in the serif and, at its end, Mine or All; under it what the list
	 * holds, how many follow-ups are due, and the oldest.
	 *
	 * @param array[]  $due       The follow-ups due of the schools shown.
	 * @param string   $who       `mine` or `all`.
	 * @param string   $find      Words to find, kept for the switch; with any, the schools shown are what Find found.
	 * @param string[] $narrow    `narrowed()`, kept for the switch.
	 * @param int      $viewer_id The viewer.
	 * @param string   $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $due, $who, $find, array $narrow, $viewer_id, $page_name ) {
		$n = count( $due );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo $page_name . WPCPM_UI::head_row( '<p class="wpcpm-head__title">' . esc_html__( 'Partnerships', 'wpcredits-program-manager' ) . '</p>' . self::who_control( $who, $find, $narrow, $viewer_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page_name() and who_control().

		if ( 0 === $n ) {
			$waits = '' === implode( '', $narrow ) && '' === self::fold( $find ) ? __( 'No follow-up is due.', 'wpcredits-program-manager' ) : __( 'No follow-up is due for the schools shown.', 'wpcredits-program-manager' );
		} else {
			$waits = sprintf(
				/* translators: 1: how many follow-ups are due, 2: a school's name, 3: the day its follow-up was due. */
				_n( '%1$s follow-up is due: %2$s, since %3$s.', '%1$s follow-ups are due. The oldest, %2$s, has been due since %3$s.', $n, 'wpcredits-program-manager' ),
				number_format_i18n( $n ),
				self::name_of( $due[0] ),
				WPCPM_Dates::day( (string) $due[0]['follow_up'] )
			);
		}

		printf(
			'<p class="wpcpm-head__lede">%1$s %2$s</p>',
			esc_html( __( 'Schools in contact with the program, from first contact to signed agreement.', 'wpcredits-program-manager' ) . ' ' . $waits ),
			WPCPM_Settings_View::link( 'areas', __( 'Choose who looks after each country', 'wpcredits-program-manager' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in link().
		);
		echo self::add_button() . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in add_button().
	}

	/**
	 * The countries that schools are in and no Administrator looks after, with how many schools each: a new application
	 * from one is assigned to nobody. Said once, over the whole program and whoever's schools are shown, and only while
	 * there is one. Not of a lead, of a test school, or of a school whose talks are set aside or closed, as the
	 * wp-admin Pipeline counted it.
	 */
	private static function render_countries() {
		$aside = array_merge( array( '' ), WPCPM_Institution_Talks::closed() );
		$found = array();

		foreach ( self::facts() as $one ) {
			$name = trim( (string) $one['country_name'] );

			if ( ! empty( $one['lead'] ) || '' === (string) $one['country'] || in_array( (string) $one['stage'], $aside, true ) || self::is_test( $one ) || WPCPM_Institution_Areas::administrator_for( (string) $one['country'] ) > 0 ) {
				continue;
			}

			$name           = '' !== $name ? $name : (string) $one['country'];
			$found[ $name ] = ( $found[ $name ] ?? 0 ) + 1;
		}

		if ( array() === $found ) {
			return;
		}

		uksort( $found, 'strcasecmp' );

		$parts = array();

		foreach ( $found as $name => $schools ) {
			/* translators: 1: a country, 2: how many schools are in it. */
			$parts[] = sprintf( __( '%1$s (%2$s)', 'wpcredits-program-manager' ), $name, number_format_i18n( $schools ) );
		}

		$n = array_sum( $found );

		if ( 1 === count( $found ) ) {
			/* translators: 1: how many schools, 2: the country, with its number of schools. */
			$words = _n( '%1$s school is in a country that no Administrator looks after: %2$s.', '%1$s schools are in a country that no Administrator looks after: %2$s.', $n, 'wpcredits-program-manager' );
		} else {
			/* translators: 1: how many schools, 2: the countries, each with its number of schools. */
			$words = __( '%1$s schools are in countries that no Administrator looks after: %2$s.', 'wpcredits-program-manager' );
		}

		$line = sprintf(
			'%1$s %2$s %3$s',
			esc_html( sprintf( $words, number_format_i18n( $n ), implode( ', ', $parts ) ) ),
			esc_html__( 'A new application from there is assigned to nobody.', 'wpcredits-program-manager' ),
			WPCPM_Settings_View::link( 'areas', __( 'Choose who looks after them', 'wpcredits-program-manager' ) )
		);

		echo WPCPM_UI::intro( '', '', 'wpcpm-talks-countries', $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above, part by part.
	}

	/**
	 * The head's one action: Add a lead, secondary, a link to the fold at the view's end, which the dashboards' opener opens.
	 *
	 * @return string Escaped markup.
	 */
	private static function add_button() {
		return '<div class="wpcpm-head__actions">' . WPCPM_UI::button(
			array(
				'label' => __( 'Add a lead', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => '#' . WPCPM_Institution_Leads::ADD_ANCHOR,
				'side'  => 'front',
				// It stays on screen after the fold opens: the opener moves the focus to the fold's summary (fix round 2, F2).
				'data'  => array( 'wpcpm-focus-card' => true ),
			)
		) . '</div>';
	}

	/**
	 * Mine or All: one small control at the head's top right, the shown one said in the muted label, the other a quiet
	 * link. No Save: the link is the switch. While an Administrator is chosen under Find the label says whose schools
	 * are shown, and the link goes to all schools.
	 *
	 * @param string   $who       `mine` or `all`.
	 * @param string   $find      Words to find, kept.
	 * @param string[] $narrow    `narrowed()`; the Administrator is not kept, the rest is.
	 * @param int      $viewer_id The viewer.
	 * @return string Escaped markup.
	 */
	private static function who_control( $who, $find, array $narrow, $viewer_id ) {
		$to_all = self::MINE === $who || '' !== $narrow['admin'];
		$label  = self::MINE === $who ? __( 'Showing your schools', 'wpcredits-program-manager' ) : __( 'Showing all schools', 'wpcredits-program-manager' );

		if ( '' !== $narrow['admin'] ) {
			$holder = self::account( $narrow['admin'] );

			if ( self::NONE === $narrow['admin'] ) {
				$label = __( 'Showing the schools not assigned yet', 'wpcredits-program-manager' );
			} elseif ( $holder < 1 ) {
				$label = __( 'Showing no school', 'wpcredits-program-manager' );
			} elseif ( (int) $viewer_id === $holder ) {
				$label = __( 'Showing your schools', 'wpcredits-program-manager' );
			} else {
				/* translators: %s: an Administrator's name. */
				$label = sprintf( __( 'Showing the schools of %s', 'wpcredits-program-manager' ), WPCPM_Institution_Assignment::label( $holder ) );
			}
		}

		return WPCPM_UI::viewing_switch(
			$label,
			$to_all ? __( 'Show all schools', 'wpcredits-program-manager' ) : __( 'Show your schools', 'wpcredits-program-manager' ),
			self::address( $to_all ? self::ALL : self::MINE, $find, array_merge( $narrow, array( 'admin' => '' ) ) )
		);
	}

	/*
	 * Find and Add a lead
	 * --------------------------------------------------------------------
	 */

	/**
	 * The one GET form of the list, over what it filters: the fields that narrow and one Show. Under it, what is chosen,
	 * each a link that takes it off; the control that says whose schools are shown stays as it is.
	 *
	 * @param string   $who       `mine` or `all`.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`.
	 * @param int      $viewer_id The viewer.
	 */
	private static function render_find( $who, $find, array $narrow, $viewer_id ) {
		$fields  = self::fields( $who, $find, $narrow, $viewer_id );
		$without = static function ( string $key ) use ( $who, $find, $narrow ): string {
			return 'find' === $key ? self::address( $who, '', $narrow ) : self::address( $who, $find, array_merge( $narrow, array( $key => '' ) ) );
		};

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Talks::VIEW_TALKS ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => WPCPM_Institution_Talks::VIEW_TALKS ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_WHO ), esc_attr( $who ) );
		echo WPCPM_UI::narrow( $fields ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::narrow().
		echo WPCPM_UI::chosen( $fields, $without, self::address( $who, '', array_fill_keys( array_keys( $narrow ), '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().
	}

	/**
	 * The list's fields, each once: the search, then an Administrator, a country, a stage and what is said of the tracks
	 * offered. `WPCPM_UI::narrow()` prints them and `WPCPM_UI::chosen()` says which hold a choice. The Administrator field's first choice is what the list
	 * shows with none picked: You while it holds the viewer's schools, All (then You) while it holds everyone's.
	 *
	 * @param string   $who       `mine` or `all`.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`.
	 * @param int      $viewer_id The viewer, first among the Administrators, as You.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( $who, $find, array $narrow, $viewer_id ) {
		$all    = __( 'All', 'wpcredits-program-manager' );
		$admins = self::administrators( self::MINE === $who ? __( 'You or nobody', 'wpcredits-program-manager' ) : $all, (int) $viewer_id );

		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-talks-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a school', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-talks-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $admins,
				'value'   => $narrow['admin'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-talks-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => $all ) + self::country_choices() + array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) ),
				'value'   => $narrow['country'],
			),
			array(
				'key'     => 'stage',
				'id'      => 'wpcpm-talks-stage',
				'name'    => self::ARG_STAGE,
				'label'   => __( 'Stage', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => $all ) + self::stage_choices(),
				'value'   => $narrow['stage'],
			),
			array(
				'key'     => 'tracks',
				'id'      => 'wpcpm-talks-tracks',
				'name'    => self::ARG_TRACKS,
				'label'   => __( 'Tracks offered', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => $all ) + WPCPM_Institution_Tracks::standing_words(),
				'value'   => $narrow['tracks'],
			),
		);
	}

	/**
	 * What the Administrator field offers, in every list of schools: nobody chosen, the reader first, then the others by
	 * name, and the schools assigned to nobody. `rows()` narrows by the key chosen.
	 *
	 * @param string $any       What the field says with nobody chosen.
	 * @param int    $viewer_id The reader.
	 * @return array<int|string, string> A user ID, '' or `none` => its words.
	 */
	public static function administrators( string $any, int $viewer_id ): array {
		$out = array(
			''         => $any,
			$viewer_id => __( 'You', 'wpcredits-program-manager' ),
		);

		foreach ( WPCPM_Institution_Assignment::choices() as $account => $name ) {
			if ( (int) $account !== $viewer_id ) {
				$out[ (int) $account ] = (string) $name;
			}
		}

		$out[ self::NONE ] = __( 'Not assigned', 'wpcredits-program-manager' );

		return $out;
	}

	/**
	 * The line over the lists: how many schools they hold, and at its end the form that asks for all of them as a CSV
	 * file. With words to find the line says where it looked. An Administrator's schools hold those of their countries
	 * that nobody is assigned to (`is_mine()`), whose rows say "Not assigned": with one of them in the lists the line
	 * says why it is there. No school, no line.
	 *
	 * @param array[]  $shown     The schools shown, as `facts()` gives them.
	 * @param string   $who       `mine` or `all`.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`.
	 * @param int      $viewer_id The viewer.
	 */
	private static function render_line( array $shown, $who, $find, array $narrow, $viewer_id ) {
		$n = count( $shown );

		if ( $n < 1 ) {
			return;
		}

		if ( '' === self::fold( $find ) || '' !== implode( '', $narrow ) ) {
			$words = self::count_words( $shown );
		} else {
			/* translators: %s: how many schools match. */
			$words = sprintf( _n( '%s school matches, among all schools', '%s schools match, among all schools', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) );
		}

		$admin  = self::narrow_value( $narrow, 'admin' );
		$holder = self::account( $admin );
		$note   = '';

		if ( self::NONE !== $admin && in_array( 0, array_map( array( __CLASS__, 'assignee' ), $shown ), true ) ) {
			if ( $holder === (int) $viewer_id ) {
				$note = __( 'Assigned to you, or in your countries and not assigned yet.', 'wpcredits-program-manager' );
			} elseif ( $holder > 0 ) {
				$names = WPCPM_Institution_Assignment::choices();
				/* translators: %s: an Administrator's name. */
				$note = sprintf( __( 'Assigned to %s, or in their countries and not assigned yet.', 'wpcredits-program-manager' ), (string) ( $names[ $holder ] ?? '' ) );
			} elseif ( self::MINE === $who && '' === self::fold( $find ) ) {
				$note = __( 'Assigned to you, or to nobody yet.', 'wpcredits-program-manager' );
			}
		}

		echo WPCPM_UI::list_head( $words, self::file_form( $who, $find, $narrow ), $note, WPCPM_Institution_Talks_Bulk_View::changes_link() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part, in file_form() and in changes_link().
	}

	/**
	 * The form that asks for the list as a CSV file: one GET form to admin-post.php with the view's choices.
	 *
	 * @param string   $who    `mine` or `all`.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return string Escaped markup.
	 */
	private static function file_form( $who, $find, array $narrow ) {
		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( array(
			'action'          => self::ACTION_CSV,
			self::ARG_WHO     => $who,
			self::ARG_FIND    => $find,
			self::ARG_ADMIN   => $narrow['admin'],
			self::ARG_COUNTRY => $narrow['country'],
			self::ARG_STAGE   => $narrow['stage'],
			self::ARG_TRACKS  => $narrow['tracks'],
		) as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button() . '</form>';
	}

	/**
	 * Add a lead: a fold, folded until a refusal comes back to it; its outcome the form's first block, linked to the box
	 * it refused, the typing kept; one primary, "Add the lead".
	 */
	private static function render_add() {
		$flash = WPCPM_Flash::take( WPCPM_Institution_Leads::ADD_FLASH );
		$flash = is_array( $flash ) && isset( $flash['text'] ) && is_string( $flash['text'] ) && '' !== $flash['text'] ? $flash : null;
		$kept  = WPCPM_Typed_Text::kept( WPCPM_Institution_Leads::ADD_FORM );
		$field = null !== $flash && isset( $flash['field'] ) && in_array( $flash['field'], WPCPM_Institution_Leads::ADD_FIELDS, true ) ? (string) $flash['field'] : '';
		$value = static function ( $name ) use ( $kept ) {
			return isset( $kept[ $name ] ) && is_scalar( $kept[ $name ] ) ? (string) $kept[ $name ] : '';
		};
		$id    = static function ( $name ) {
			return 'wpcpm-add-lead-' . str_replace( '_', '-', (string) $name );
		};
		$box   = static function ( $name, $label, array $more = array() ) use ( $value, $id, $field, $flash ) {
			return WPCPM_UI::field(
				array_merge(
					array(
						'type'    => 'text',
						'id'      => $id( $name ),
						'name'    => $name,
						'label'   => $label,
						'value'   => $value( $name ),
						'problem' => $name === $field ? (string) $flash['text'] : '',
					),
					$more
				)
			);
		};

		WPCPM_Dashboard_Card::open(
			array(
				'key'           => 'add-lead',
				'title'         => __( 'Add a lead', 'wpcredits-program-manager' ),
				// How to do this, as the Administrator Dashboard's other cards carry it (G7b).
				'help'          => WPCPM_Guide_Jobs::link( 'add-lead', __( 'Add a lead', 'wpcredits-program-manager' ) ),
				'open'          => null !== $flash,
				'prefix'        => 'wpcpm-',
				'id_on'         => 'section',
				'section_class' => '',
			)
		);

		$out = sprintf(
			'<form method="post" action="%1$s" novalidate data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Adding', 'wpcredits-program-manager' )
		)
			. WPCPM_UI::nonce( WPCPM_Institution_Leads::ACTION_ADD )
			. sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Institution_Leads::ACTION_ADD ) )
			. ( null !== $flash ? WPCPM_Dashboard_Card::message( 'error', (string) $flash['text'], 'wpcpm-talks__message', '' !== $field ? $id( $field ) : '' ) : '' )
			. $box(
				'name',
				__( 'Name', 'wpcredits-program-manager' ),
				array(
					'need'          => 'required',
					'required_attr' => false,
					'attrs'         => array( 'maxlength' => WPCPM_Institution_Leads::MAX_LENGTHS['name'] ),
				)
			)
			. $box( 'city', __( 'City', 'wpcredits-program-manager' ), array( 'attrs' => array( 'maxlength' => WPCPM_Institution_Leads::MAX_LENGTHS['city'] ) ) )
			. $box(
				'country',
				__( 'Country', 'wpcredits-program-manager' ),
				array(
					'type'    => 'combo',
					'options' => array( '' => __( 'Choose a country', 'wpcredits-program-manager' ) ) + WPCPM_Countries::options(),
					'find'    => __( 'Type to find a country', 'wpcredits-program-manager' ),
					'none'    => __( 'No country has that name.', 'wpcredits-program-manager' ),
					/* translators: %s: how many countries the list shows, as a number. */
					'count'   => __( 'Countries in the list: %s', 'wpcredits-program-manager' ),
				)
			)
			. $box( 'contact_person', __( 'Contact person', 'wpcredits-program-manager' ), array( 'attrs' => array( 'maxlength' => WPCPM_Institution_Leads::MAX_LENGTHS['contact_person'] ) ) )
			. $box(
				'contact_email',
				__( 'Contact\'s email', 'wpcredits-program-manager' ),
				array(
					'type'  => 'email',
					'attrs' => array( 'maxlength' => 200 ),
				)
			)
			. $box(
				'help_desk',
				__( 'Help desk link', 'wpcredits-program-manager' ),
				array(
					'attrs' => array(
						'maxlength' => 500,
						'inputmode' => 'url',
					),
				)
			)
			. $box( 'next_step', __( 'Next step', 'wpcredits-program-manager' ), array( 'attrs' => array( 'maxlength' => WPCPM_Institution_Leads::MAX_LENGTHS['next_step'] ) ) )
			. $box( 'follow_up', __( 'Follow up on', 'wpcredits-program-manager' ), array( 'type' => 'date' ) )
			. WPCPM_UI::field(
				array(
					'type'  => 'textarea',
					'id'    => $id( 'note' ),
					'name'  => 'note',
					'label' => __( 'Note', 'wpcredits-program-manager' ),
					'value' => $value( 'note' ),
					'rows'  => 4,
					'attrs' => array( 'maxlength' => WPCPM_Institution_Talk_Notes::MAX_LENGTH ),
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Add the lead', 'wpcredits-program-manager' ),
							'side'  => 'front',
						)
					),
				)
			)
			. '</form>';

		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in WPCPM_Dashboard_Card::message().

		WPCPM_Dashboard_Card::close();
	}

	/*
	 * The lists
	 * --------------------------------------------------------------------
	 */

	/**
	 * The follow-ups due: a table, oldest first, never cut: the school (its talks' page), the next step, whose it is and the
	 * day. Whose it is, is who the school is assigned to, as its row in the lists says it.
	 *
	 * @param array[] $due `WPCPM_Institution_Talks::due()`.
	 */
	private static function render_due( array $due ) {
		if ( array() === $due ) {
			return;
		}

		$school  = array(
			'key'    => 'school',
			'label'  => __( 'School', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$next    = array(
			'key'   => 'next',
			'label' => __( 'Next step', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$admin   = array(
			'key'   => 'administrator',
			'label' => __( 'Administrator', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$day     = array(
			'key'   => 'day',
			'label' => __( 'Follow up on', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$heading = 'wpcpm-talks-due-heading';
		$out     = '<section class="wpcpm-talks-view__due">'
			. WPCPM_UI::heading( __( 'Follow-ups due', 'wpcredits-program-manager' ), 'h2', $heading )
			. WPCPM_UI::table_open( array( $school, $next, $admin, $day ), array( 'labelledby' => $heading ) );

		foreach ( $due as $one ) {
			$step  = trim( (string) $one['next_step'] );
			$whose = WPCPM_Institution_Assignment::label( self::assignee( $one ) );
			$out  .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $school, self::name_link( $one ) . WPCPM_Institution_Groups::part_line( (string) $one['key'], self::part_of( $one ) ) )
				. ( '' !== $step ? WPCPM_UI::cell( $next, WPCPM_UI::breakable( $step ) ) : WPCPM_UI::cell( $next, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' ) )
				. ( '' !== $whose ? WPCPM_UI::cell( $admin, WPCPM_UI::breakable( $whose ) ) : WPCPM_UI::cell( $admin, esc_html__( 'Not assigned', 'wpcredits-program-manager' ), 'empty' ) )
				. WPCPM_UI::cell( $day, WPCPM_UI::whole( WPCPM_Dates::day( (string) $one['follow_up'] ) ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close() . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The schools by stage, in `drawn_stages()`'s order: each stage that holds one is a fold.
	 *
	 * @param array[]  $shown  The schools shown, in order.
	 * @param string   $who    `mine` or `all`.
	 * @param string[] $narrow `narrowed()`.
	 * @param array[]  $due    The follow-ups due of the schools shown (`WPCPM_Institution_Talks::due()`).
	 * @param int      $viewer_id The viewer.
	 */
	private static function render_stages( array $shown, $who, array $narrow, array $due, $viewer_id ) {
		$groups = self::by_stage( $shown );

		if ( array() === $groups ) {
			$tab  = '';
			$more = array();

			if ( '' === implode( '', $narrow ) ) {
				$none = self::MINE === $who ? __( 'You have no school in Partnerships yet.', 'wpcredits-program-manager' ) : __( 'No school is in Partnerships yet.', 'wpcredits-program-manager' );
			} else {
				$none = __( 'No school matches.', 'wpcredits-program-manager' );
			}

			// Another Administrator's schools are looked for among all of them, whoever reads.
			if ( self::MINE === $who && '' === $narrow['admin'] ) {
				$tab  = __( 'Your schools', 'wpcredits-program-manager' );
				$more = WPCPM_UI::wider( count( self::rows( self::facts(), self::ALL, $viewer_id, '', $narrow ) ), __( 'All schools', 'wpcredits-program-manager' ), self::address( self::ALL, '', $narrow ) );
			}

			echo WPCPM_UI::none_found( $none, self::fields( $who, '', $narrow, $viewer_id ), $tab, $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		$due_keys = array_column( $due, 'key' );

		echo '<div class="wpcpm-talks-view__stages">';

		foreach ( $groups as $group ) {
			self::render_group( $group, $who, $narrow, $due_keys );
		}

		echo '</div>';
	}

	/**
	 * The stages a school's talks go through, in their order: Lead, then the agreement's order up to Confirmed.
	 *
	 * @return string[]
	 */
	private static function talk_stages() {
		$order = WPCPM_Institution_Agreement::STAGE_ORDER;
		$at    = array_search( WPCPM_Institution_Talks::STAGE_CONFIRMED, $order, true );

		return array_merge( array( WPCPM_Institution_Talks::STAGE_LEAD ), false === $at ? $order : array_slice( $order, 0, (int) $at + 1 ) );
	}

	/**
	 * Whether a stage's fold stands open: it holds a follow-up due; the list is narrowed, so every school left is one a
	 * filter found; or it holds a school that is still selected, after a change that was refused or gone back from, so that
	 * what is selected is seen.
	 *
	 * @param string[] $keys     The keys of the stage's schools.
	 * @param string[] $narrow   `narrowed()`.
	 * @param string[] $due_keys The keys of the schools with a follow-up due.
	 * @return bool
	 */
	private static function stands_open( array $keys, array $narrow, array $due_keys ) {
		return '' !== implode( '', $narrow ) || array() !== array_intersect( $keys, $due_keys ) || array() !== array_intersect( $keys, self::$ticked );
	}

	/**
	 * One stage's group: a fold of the parts with its count in words on its line, the first `SHOWN` rows in it, and one
	 * quiet "Show all N" when it holds more, unless it is the group asked for whole (`ARG_WHOLE`), which stands open.
	 *
	 * @param array    $group    An entry of `by_stage()`: the stage and its schools in order.
	 * @param string   $who      `mine` or `all`.
	 * @param string[] $narrow   `narrowed()`.
	 * @param string[] $due_keys The keys of the schools with a follow-up due.
	 */
	private static function render_group( array $group, $who, array $narrow, array $due_keys ) {
		$rows   = $group['rows'];
		$keys   = array_column( $rows, 'key' );
		$slug   = self::slug( $group['stage'] );
		$id     = 'wpcpm-talks-stage-' . $slug;
		$n      = count( $rows );
		$phrase = self::count_words( $rows );
		$active = 0;

		foreach ( $rows as $one ) {
			$active += (int) self::students_now( $one ) > 0 && ! self::is_test( $one ) ? 1 : 0;
		}

		if ( $active > 0 ) {
			/* translators: 1: how many schools are at a stage, as "8 schools", 2: how many of them have students on the program now. */
			$phrase = sprintf( __( '%1$s, %2$s with students now', 'wpcredits-program-manager' ), $phrase, number_format_i18n( $active ) );
		}

		// Whole, when asked for, or when a school that is selected stands past the first rows.
		$held = array_keys( array_intersect( $keys, self::$ticked ) );
		$all  = self::asked( self::ARG_WHOLE ) === $slug || ( array() !== $held && max( $held ) >= self::SHOWN );
		$cut  = ! $all && $n > self::SHOWN;

		printf( '<section class="wpcpm-ui-fold-card" id="%1$s"><details class="wpcpm-ui-fold"%2$s><summary class="wpcpm-ui-fold__head">', esc_attr( $id ), $all || self::stands_open( $keys, $narrow, $due_keys ) ? ' open' : '' );

		$head = WPCPM_UI::fold_head(
			array(
				'size'   => 'card',
				'title'  => '' !== $group['stage'] ? $group['stage'] : __( 'No stage', 'wpcredits-program-manager' ),
				'phrase' => $phrase,
				'picks'  => true,
			)
		);

		echo $head . '</summary><div class="wpcpm-ui-fold__body">' . WPCPM_UI::list_open( array( 'titles' => 'names' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_head().

		foreach ( $cut ? array_slice( $rows, 0, self::SHOWN ) : $rows as $one ) {
			echo self::row( $one, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row().
		}

		echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

		if ( $cut ) {
			$more = WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							/* translators: %s: how many schools the group holds. */
							'label' => sprintf( __( 'Show all %s', 'wpcredits-program-manager' ), number_format_i18n( $n ) ),
							'kind'  => 'quiet',
							'href'  => self::address( $who, '', $narrow, array( self::ARG_WHOLE => $slug ) ) . '#' . $id,
							'side'  => 'front',
						)
					),
				)
			);

			echo $more; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button() and WPCPM_UI::actions().
		}

		echo '</div></details></section>';
	}

	/**
	 * What Find found: a heading with the count in words over the list, each row's stage its status tag ("Closed" for a
	 * closed lead); "No school matches that name." when none. Within a narrowing neither line says that it looked in all
	 * the talks.
	 *
	 * @param array[]  $found  The schools found.
	 * @param string[] $narrow `narrowed()`.
	 * @param array[]  $fields `fields()`.
	 */
	private static function render_found( array $found, array $narrow, array $fields ) {
		$within = '' !== implode( '', $narrow );

		echo '<section class="wpcpm-talks-view__found">';

		if ( array() === $found ) {
			echo WPCPM_UI::none_found( $within ? __( 'No school matches.', 'wpcredits-program-manager' ) : __( 'No school matches that name.', 'wpcredits-program-manager' ), $fields ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().
			echo '</section>';

			return;
		}

		echo WPCPM_UI::list_open( array( 'titles' => 'names' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

		foreach ( $found as $one ) {
			echo self::row( $one, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row().
		}

		echo WPCPM_UI::list_close() . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * One school's row (Task 16 fix round 1, V5): its name (its talks' page), at most one status tag, and its facts. Due
	 * is said by the table of follow-ups due alone, so no row is red. The tag is "Closed" for a closed lead, else "Not
	 * assigned" for a school nobody who manages the program is assigned to; never a fact as well. The facts: in what Find
	 * found the stage first ("No stage" for none), as text; then where it is, its Administrator, the next step and the
	 * follow-up day.
	 *
	 * @param array $one   `facts()`.
	 * @param bool  $found Whether the row is one Find found.
	 * @return string Escaped markup.
	 */
	private static function row( array $one, $found ) {
		$assigned = self::assignee( $one );
		$tag      = null;

		if ( ! empty( $one['closed'] ) ) {
			$tag = array(
				'words' => __( 'Closed', 'wpcredits-program-manager' ),
				'tone'  => '',
			);
		} elseif ( self::is_test( $one ) ) {
			$tag = array(
				'words' => _x( 'Test', 'the mark beside a test institution', 'wpcredits-program-manager' ),
				'tone'  => '',
			);
		} elseif ( $assigned < 1 ) {
			$tag = array(
				'words' => __( 'Not assigned', 'wpcredits-program-manager' ),
				'tone'  => '',
			);
		}

		$facts = array();

		if ( $found ) {
			$facts[] = '' !== (string) $one['stage'] ? (string) $one['stage'] : __( 'No stage', 'wpcredits-program-manager' );
		}

		$part = WPCPM_Institution_Groups::part_words( (string) $one['key'], self::part_of( $one ) );

		if ( '' !== $part ) {
			$facts[] = array( 'html' => $part );
		}

		$place = implode(
			', ',
			array_filter(
				array( trim( (string) $one['city'] ), trim( (string) $one['country_name'] ) ),
				static function ( $part ) {
					return '' !== $part;
				}
			)
		);

		if ( '' !== $place ) {
			$facts[] = array( 'html' => WPCPM_UI::breakable( $place ) );
		}

		if ( $assigned > 0 ) {
			$facts[] = array( 'html' => WPCPM_UI::breakable( WPCPM_Institution_Assignment::label( $assigned ) ) );
		}

		$now = (int) self::students_now( $one );

		if ( $now > 0 ) {
			/* translators: %s: a number of students. */
			$facts[] = array( 'html' => WPCPM_UI::whole( sprintf( _n( '%s student now', '%s students now', $now, 'wpcredits-program-manager' ), number_format_i18n( $now ) ) ) );
		}

		$quiet = (int) self::quiet( $one );

		if ( $quiet > 0 ) {
			/* translators: %s: how many of a school's students are on the page Students gone quiet. */
			$facts[] = array( 'html' => WPCPM_UI::whole( sprintf( _n( '%s quiet student', '%s quiet students', $quiet, 'wpcredits-program-manager' ), number_format_i18n( $quiet ) ) ) );
		}

		if ( '' !== trim( (string) $one['next_step'] ) ) {
			$facts[] = array( 'html' => WPCPM_UI::breakable( trim( (string) $one['next_step'] ) ) );
		}

		$day = WPCPM_Dates::day( (string) $one['follow_up'] );

		if ( '' !== $day ) {
			/* translators: %s: the day of the follow-up. */
			$facts[] = array( 'html' => WPCPM_UI::whole( sprintf( __( 'Follow up on %s', 'wpcredits-program-manager' ), $day ) ) );
		}

		return WPCPM_UI::row(
			array(
				'pick'      => WPCPM_Institution_Talks_Bulk_View::box( $one, self::name_of( $one ), in_array( (string) $one['key'], self::$ticked, true ) ),
				'name_html' => WPCPM_UI::breakable( self::name_of( $one ) ),
				'href'      => self::with_choices( (string) WPCPM_Institution_Talks::url( (string) $one['key'] ) ),
				'tag'       => $tag,
				'facts'     => $facts,
			)
		);
	}

	/**
	 * A school's name, its key when it has none.
	 *
	 * @param array $one `facts()`.
	 * @return string
	 */
	private static function name_of( array $one ) {
		return '' !== trim( (string) $one['name'] ) ? trim( (string) $one['name'] ) : (string) $one['key'];
	}

	/**
	 * A school's name as a link to its talks' page, the name breakable.
	 *
	 * @param array $one `facts()`.
	 * @return string Escaped markup.
	 */
	private static function name_link( array $one ) {
		$url  = self::with_choices( (string) WPCPM_Institution_Talks::url( (string) $one['key'] ) );
		$name = WPCPM_UI::breakable( self::name_of( $one ) );

		return '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $name . '</a>' : $name;
	}

	/**
	 * What a school is part of, from the facts the view already read, so no row asks the index again for it.
	 *
	 * @param array $one `facts()`.
	 * @return string As the facts hold it; '' for a lead and for a school that is no department.
	 */
	private static function part_of( array $one ) {
		return isset( $one['part_of'] ) && is_string( $one['part_of'] ) ? $one['part_of'] : '';
	}

	/*
	 * A lead's page
	 * --------------------------------------------------------------------
	 */

	/**
	 * A lead's page: the head, the way back to the list and the lead's name, then its Partnership card, which does not say
	 * the name again.
	 * A lead that became an institution says so, its name a link to the school's Partnership card (Task 16 fix round 1, G1: the
	 * assignee's email still points here); any other key says it is no lead in the talks.
	 *
	 * @param string $key   The lead key asked for.
	 * @param array  $frame What `render()` was given.
	 */
	private static function render_lead( $key, array $frame ) {
		$facts  = WPCPM_Institution_Talks::is_lead_key( $key ) ? WPCPM_Institution_Talks::facts( $key ) : null;
		$became = null === $facts && current_user_can( WPCPM_Roles::CAP_MANAGE ) ? WPCPM_Institution_Leads::promoted_to( $key ) : '';
		$school = '' !== $became ? WPCPM_Institution_Talks::facts( $became ) : null;

		$line = '';

		if ( null !== $school ) {
			$line = sprintf(
				'<p class="wpcpm-head__lede">%s</p>',
				sprintf(
					/* translators: %s: the school's name, a link to its Partnership card. */
					esc_html__( 'This lead is an institution now: %s.', 'wpcredits-program-manager' ),
					self::name_link( $school )
				)
			);
		} elseif ( null === $facts ) {
			$line = sprintf( '<p class="wpcpm-head__lede">%s</p>', esc_html__( 'This lead is not in Partnerships.', 'wpcredits-program-manager' ) );
		}

		// A note refused for a lead whose page has no card to show it on: one message in the view's own column, directly
		// above the page's own line, which says why (round 3, P2).
		$refused = null === $facts && WPCPM_Institution_Talks::take_refused_note( $key );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo (string) $frame['page_name'] . self::way_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page_name() and WPCPM_UI::way_back().
		printf( '<h2 class="wpcpm-head__title">%s</h2>', null !== $facts ? WPCPM_UI::breakable( self::name_of( $facts ) ) : esc_html__( 'Partnerships', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::breakable().

		if ( ! $refused ) {
			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in name_link().
		}

		echo '</div></header>';

		if ( $refused ) {
			echo WPCPM_Dashboard_Card::message( 'error', __( 'The note was not added.', 'wpcredits-program-manager' ), 'wpcpm-talks__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in name_link().
		}

		self::messages( $frame );

		if ( null !== $facts ) {
			echo WPCPM_Presence::line( 'school', (string) $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Presence::line().
			WPCPM_Institution_Talks::render( $key, array( 'named' => false ) );
		}
	}
}
