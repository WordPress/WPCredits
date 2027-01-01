<?php
/**
 * The AI Mentor transcripts: the Administrator Dashboard's view of what the AI Mentor said to each account (AI Mentor R3).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the accounts that talked with the AI Mentor in the last 90 days and, one at a time, draws an account's transcript.
 *
 * **The view is the dashboard page itself**, at `?wpcpm_view=ai-mentor`, gated as the page is (its access level and
 * `CAP_MANAGE`, checked by `WPCPM_Administrators_Dashboard::render()` before this class is asked for anything); the
 * renderer checks the capability again, since it writes. The Student Report Card's manager line links here with
 * `wpcpm_tutor_record`, the student's record ID.
 *
 * **Reading a transcript is recorded**: each time one is drawn for a valid record ID that has rows, the audit log gets a
 * row holding the record ID and the reader and nothing of the conversation, and the last five such rows are shown as
 * "Read by". The list writes nothing, and nothing is recorded of a search.
 */
final class WPCPM_Tutor_Transcripts_View {

	/** The query argument the view is asked for by, and its one value. */
	const ARG  = 'wpcpm_view';
	const VIEW = 'ai-mentor';

	/** The query argument that picks one account's transcript: the student's record ID. */
	const RECORD_ARG = 'wpcpm_tutor_record';

	/** The stylesheet handle. */
	const STYLE = 'wpcpm-tutor-transcripts';

	/** How many readers "Read by" lists. */
	const READERS = 5;

	/** Find: a student's name or email address. */
	const ARG_FIND = 'wpcpm_transcripts_find';

	/** The list's prefix for its page and rows (`WPCPM_List_State`), and for the search a transcript leads back to. */
	private const PREFIX = 'wpcpm_transcripts';

	/** Where a transcript holds what the AI Mentor remembers about the student. */
	private const MEMORY_ID = 'wpcpm-tutor-memory';

	/**
	 * Register (but do not enqueue) the stylesheet, over the Administrator Dashboard's.
	 */
	public static function register_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/tutor-transcripts.css',
				array( WPCPM_Administrators_Dashboard::STYLE ),
				WPCPM_VERSION
			);
		}
	}

	/**
	 * Whether this request asks the dashboard page for this view.
	 *
	 * @return bool
	 */
	public static function is_requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		return isset( $_GET[ self::ARG ] ) && self::VIEW === sanitize_key( wp_unslash( $_GET[ self::ARG ] ) );
	}

	/**
	 * The view's address, or one account's transcript's, or '' while the dashboard page has none.
	 *
	 * @param string $record A student's record ID for that account's transcript, or '' for the list.
	 * @return string
	 */
	public static function url( $record = '' ) {
		$page = WPCPM_Administrators_Dashboard::page_url();

		if ( '' === $page ) {
			return '';
		}

		$url = add_query_arg( self::ARG, self::VIEW, $page );

		return '' === (string) $record ? $url : add_query_arg( self::RECORD_ARG, (string) $record, $url );
	}

	/**
	 * Whether the menu shows the view: while the AI Mentor is open to every student, or the setting lists a
	 * login, or the store keeps a conversation.
	 *
	 * @return bool
	 */
	public static function shown() {
		if ( class_exists( 'WPCPM_Tutor' ) && ( WPCPM_Tutor::open_to_anyone() || array() !== WPCPM_Tutor::accounts() ) ) {
			return true;
		}

		return class_exists( 'WPCPM_Tutor_Store' ) && array() !== WPCPM_Tutor_Store::accounts();
	}

	/**
	 * Draw the view: one account's transcript when the request names a record with rows, else the list.
	 *
	 * @param string $eyebrow The page's name, as markup the caller escaped (`WPCPM_Administrators_Dashboard::page_name()`).
	 */
	public static function render_view( $eyebrow = '' ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		wp_enqueue_style( self::STYLE );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read; what it records is the opening itself.
		$record = isset( $_GET[ self::RECORD_ARG ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ self::RECORD_ARG ] ) ) ) : '';
		$rows   = WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) ) ? WPCPM_Tutor_Store::by_record( $record ) : array();

		if ( array() === $rows ) {
			self::render_list( $eyebrow );
		} else {
			// The opening is recorded before the transcript is drawn, and a transcript whose opening could not be recorded
			// is not drawn: the list is, with a notice.
			$logged = WPCPM_Institution_Audit::record_tutor_read( $record, get_current_user_id() );

			if ( is_wp_error( $logged ) || ! is_int( $logged ) || $logged < 1 ) {
				self::render_list( $eyebrow, __( 'This transcript could not be opened just now. Try again in a moment.', 'wpcredits-program-manager' ) );
			} else {
				self::render_transcript( $eyebrow, $record, $rows );
			}
		}
	}

	/**
	 * The accounts with turns in the last 90 days, newest first: a page of them, or of those the search leaves.
	 *
	 * @param string $eyebrow The page's name, escaped by its builder.
	 * @param string $notice  A notice to show above the list, or ''.
	 */
	private static function render_list( $eyebrow, $notice = '' ) {
		$head = WPCPM_UI::record_head(
			array(
				'page_name' => $eyebrow,
				'name'      => __( 'AI Mentor transcripts', 'wpcredits-program-manager' ),
			)
		);

		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::record_head(), and the link in it where it is built.

		if ( '' !== $notice ) {
			echo WPCPM_UI::intro( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		$accounts = WPCPM_Tutor_Store::accounts();

		if ( array() === $accounts ) {
			echo WPCPM_UI::intro( __( 'No AI Mentor conversations in the last 90 days.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		// Read once for the page: a row's name, address and school come from these.
		cache_users( array_map( 'intval', array_column( $accounts, 'user_id' ) ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A search, read to draw the list.
		$find    = isset( $_GET[ self::ARG_FIND ] ) && is_string( $_GET[ self::ARG_FIND ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ self::ARG_FIND ] ) ) ) : '';
		$state   = WPCPM_List_State::read( self::PREFIX, array(), '', 'asc', null, get_current_user_id() );
		$page    = WPCPM_List_State::slice( self::matching( $accounts, $find ), $state );
		$chosen  = array( self::ARG_FIND => $find );
		$address = static function ( array $args ) use ( $chosen ): string {
			return WPCPM_List_State::address( self::url(), $chosen + $args );
		};
		$without = static function (): string {
			return self::url();
		};
		$fields  = array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-transcripts-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find by name or email address', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
		);

		echo '<form method="get" role="search">' . WPCPM_UI::hidden_fields( self::url(), array() ) . WPCPM_UI::narrow( $fields ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::chosen( $fields, $without, self::url() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( $page['total'] < 1 ) {
			echo WPCPM_UI::none_found( __( 'No student matches.', 'wpcredits-program-manager' ), $fields ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		/* translators: %s: how many accounts the list holds. */
		$count = sprintf( _n( '%s account', '%s accounts', (int) $page['total'], 'wpcredits-program-manager' ), number_format_i18n( $page['total'] ) );

		echo WPCPM_UI::list_head( $count, '', __( 'Wrote with the AI Mentor in the last 90 days.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head().

		self::render_rows( $page['rows'], $chosen + WPCPM_List_State::args( $state ) );

		echo WPCPM_List_State::paging( __( 'AI Mentor transcripts, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::paging().
	}

	/**
	 * The accounts a search leaves: those whose name or email address holds the words. An account that is no longer there
	 * goes by its record, as its row does.
	 *
	 * @param array[] $accounts `WPCPM_Tutor_Store::accounts()`.
	 * @param string  $find     The words; '' leaves every account.
	 * @return array[] In the same order.
	 */
	private static function matching( array $accounts, string $find ): array {
		if ( '' === $find ) {
			return $accounts;
		}

		$words = self::fold( $find );
		$out   = array();

		foreach ( $accounts as $account ) {
			$user = get_userdata( (int) $account['user_id'] );
			$name = self::student_name( array( (int) $account['user_id'] ), (string) $account['student_record'] );

			if ( false !== strpos( self::fold( $name . "\n" . ( $user ? (string) $user->user_email : '' ) ), $words ) ) {
				$out[] = $account;
			}
		}

		return $out;
	}

	/**
	 * Text with its accents and capitals taken off, so a search finds "Łucja" by "lucja".
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * The list's table: a page's accounts, each name the way to its transcript, the student's school under it.
	 *
	 * @param array[] $accounts The page's rows of `WPCPM_Tutor_Store::accounts()`.
	 * @param array   $chosen   What the reader had chosen in the list, which a transcript's address keeps for the way back.
	 */
	private static function render_rows( array $accounts, array $chosen ) {
		$student  = array(
			'key'    => 'student',
			'label'  => __( 'Student', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$messages = array(
			'key'   => 'messages',
			'label' => __( "Student's messages", 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$last     = array(
			'key'   => 'last',
			'label' => __( 'Last message', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$out      = WPCPM_UI::table_open(
			array( $student, $messages, $last ),
			array( 'caption' => __( 'AI Mentor transcripts', 'wpcredits-program-manager' ) )
		);

		foreach ( $accounts as $account ) {
			$id   = (string) $account['student_record'];
			$name = esc_html( self::student_name( array( (int) $account['user_id'] ), $id ) );
			$link = WPCPM_People_Keys::is_enrollment_key( trim( $id ) ) ? '<a href="' . esc_url( WPCPM_List_State::address( self::url( $id ), $chosen ) ) . '">' . $name . '</a>' : $name;
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $student, $link . self::school_line( (int) $account['user_id'] ) )
				. WPCPM_UI::cell( $messages, esc_html( number_format_i18n( (int) $account['turns'] ) ) )
				. WPCPM_UI::cell( $last, esc_html( self::when( (string) $account['last'] ) ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the table parts; each value through esc_html() above, the link through esc_url().
	}

	/**
	 * The line under a student's name: their school, or that they have none. Nothing for an account that is no longer
	 * there, of which the site knows no school.
	 *
	 * @param int $account The student's account.
	 * @return string Escaped markup.
	 */
	private static function school_line( int $account ): string {
		if ( ! get_userdata( $account ) ) {
			return '';
		}

		$school = WPCPM_Quiet_Students::school( $account );

		return WPCPM_UI::cell_sub( '' !== $school ? $school : __( 'No institution', 'wpcredits-program-manager' ), '', true );
	}

	/**
	 * The words that name a student in the list and a transcript's heading: their account's name. The record
	 * ID stands in when no account of the record is there any more, or when several accounts share it (the
	 * transcript then labels each one's turns).
	 *
	 * @param int[]  $user_ids The accounts behind the record.
	 * @param string $record   The student's record ID.
	 * @return string Unescaped.
	 */
	private static function student_name( array $user_ids, $record ) {
		$user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );

		if ( 1 === count( $user_ids ) ) {
			$user = get_userdata( $user_ids[0] );

			if ( $user && '' !== trim( (string) $user->display_name ) ) {
				return (string) $user->display_name;
			}
		}

		return (string) $record;
	}

	/**
	 * One account's transcript: the conversation, then what the AI Mentor remembers about the student, then who read it.
	 *
	 * @param string $eyebrow The page's name, escaped by its builder.
	 * @param string $record  The student's record ID.
	 * @param array  $rows    What `WPCPM_Tutor_Store::by_record()` returned.
	 */
	private static function render_transcript( $eyebrow, $record, array $rows ) {
		$transcript_uids = array();

		foreach ( $rows as $row ) {
			$row_uid = is_array( $row ) && ! empty( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $row_uid > 0 && ! in_array( $row_uid, $transcript_uids, true ) ) {
				$transcript_uids[] = $row_uid;
			}
		}

		$memory_entries = self::memory_entries( $record, $rows );
		$school         = 1 === count( $transcript_uids ) ? WPCPM_Quiet_Students::school( $transcript_uids[0] ) : '';

		$head = WPCPM_UI::record_head(
			array(
				'page_name' => $eyebrow,
				'back'      => array(
					'label' => __( 'AI Mentor transcripts', 'wpcredits-program-manager' ),
					'href'  => WPCPM_List_State::address( self::url(), WPCPM_List_State::carried( self::PREFIX ) ),
				),
				'name'      => sprintf(
					/* translators: %s: the student's name, or their record ID when their account is no longer there. */
					__( 'Transcript of %s', 'wpcredits-program-manager' ),
					self::student_name( $transcript_uids, $record )
				),
				'facts'     => array(
					$school,
					// A long conversation stands over it, so the head leads there.
					array( 'html' => array() === $memory_entries ? '' : '<a href="#' . esc_attr( self::MEMORY_ID ) . '">' . esc_html( self::memory_title() ) . '</a>' ),
				),
			)
		);

		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::record_head(), and the link in it where it is built.

		$all_uids = $transcript_uids;

		foreach ( $memory_entries as $entry ) {
			$entry_uid = (int) $entry['user_id'];

			if ( $entry_uid > 0 && ! in_array( $entry_uid, $all_uids, true ) ) {
				$all_uids[] = $entry_uid;
			}
		}

		$shared_accounts = count( $all_uids ) > 1;

		$when    = array(
			'key'    => 'when',
			'label'  => __( 'Time', 'wpcredits-program-manager' ),
			'kind'   => 'date',
			'header' => 'row',
		);
		$who     = array(
			'key'   => 'who',
			'label' => __( 'From', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$message = array(
			'key'   => 'message',
			'label' => __( 'Message', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$out     = WPCPM_UI::table_open(
			array( $when, $who, $message ),
			array( 'caption' => __( 'Transcript', 'wpcredits-program-manager' ) )
		);

		foreach ( $rows as $row ) {
			$role    = (string) $row['role'];
			$from    = self::role_label( $role );
			$row_uid = ! empty( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $shared_accounts && $row_uid > 0 && WPCPM_Tutor_Store::ROLE_STUDENT === $role ) {
				$account_label = sprintf(
					/* translators: %d: WordPress account ID. */
					__( 'Account #%d', 'wpcredits-program-manager' ),
					$row_uid
				);
				$from = sprintf(
					/* translators: 1: role label (Student), 2: account label (Account #12). */
					__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
					$from,
					$account_label
				);
			}

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $when, esc_html( self::when( (string) $row['created_gmt'] ) ) )
				. WPCPM_UI::cell( $who, esc_html( $from ) )
				. WPCPM_UI::cell( $message, self::message_html( $row ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the table parts; each cell through esc_html() or message_html().

		self::render_memory( $memory_entries, $shared_accounts );

		echo '<section>';
		echo WPCPM_UI::heading( __( 'Read by', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		$lines = array();

		foreach ( WPCPM_Institution_Audit::tutor_reads( $record, self::READERS ) as $read ) {
			$user    = get_userdata( (int) $read['actor'] );
			$lines[] = sprintf(
				/* translators: 1: an Administrator's name, 2: a date and time. */
				__( '%1$s, %2$s', 'wpcredits-program-manager' ),
				$user ? (string) $user->display_name : __( 'A former Administrator', 'wpcredits-program-manager' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $read['time'] )
			);
		}

		echo WPCPM_UI::checklist( $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::checklist().
		echo '</section>';
	}

	/**
	 * Resolve eligible accounts for a record and load their stored learner memory without ever
	 * querying the memory table for an account that is not eligible.
	 *
	 * @param string $record The student's record ID.
	 * @param array  $rows   What `WPCPM_Tutor_Store::by_record()` returned.
	 * @return array<int, array{user_id:int,profile:array,has_profile:bool,summaries:array}>
	 */
	private static function memory_entries( $record, array $rows ): array {
		if ( ! class_exists( 'WPCPM_Tutor_Memory' ) || ! WPCPM_Tutor_Memory::switches_on() ) {
			return array();
		}

		$row_uids       = array();
		$candidate_uids = array();

		foreach ( $rows as $row ) {
			$uid = is_array( $row ) && ! empty( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $uid > 0 && ! in_array( $uid, $row_uids, true ) && WPCPM_Tutor_Memory::is_eligible_account( $uid ) ) {
				$row_uids[]       = $uid;
				$candidate_uids[] = $uid;
			}
		}

		if ( class_exists( 'WPCPM_Tutor' ) && WPCPM_Tutor::open_to_anyone() ) {
			// Every student: the record's own account, whoever wrote the rows.
			$user = class_exists( 'WPCPM_Students_Sync' ) ? WPCPM_Students_Sync::user_for_record( (string) $record ) : null;
			$uid  = $user instanceof WP_User ? (int) $user->ID : 0;

			if ( $uid > 0 && ! in_array( $uid, $candidate_uids, true ) && WPCPM_Tutor_Memory::is_eligible_account( $uid ) ) {
				$candidate_uids[] = $uid;
			}
		} elseif ( class_exists( 'WPCPM_Tutor' ) && class_exists( 'WPCPM_Mentor_Calls' ) && function_exists( 'get_user_by' ) ) {
			foreach ( WPCPM_Tutor::accounts() as $login ) {
				$user = get_user_by( 'login', $login );

				if ( ! $user instanceof WP_User || empty( $user->ID ) ) {
					continue;
				}

				$uid = (int) $user->ID;

				if ( ! in_array( $uid, $candidate_uids, true )
					&& WPCPM_Tutor_Memory::is_eligible_account( $uid )
					&& (string) WPCPM_Mentor_Calls::student_record( $uid ) === (string) $record
				) {
					$candidate_uids[] = $uid;
				}
			}
		}

		if ( array() === $candidate_uids || ! WPCPM_Tutor_Memory::exists() ) {
			return array();
		}

		$uids = $row_uids;

		foreach ( WPCPM_Tutor_Memory::account_ids_by_record( (string) $record, $candidate_uids ) as $uid ) {
			if ( $uid > 0 && ! in_array( $uid, $uids, true ) ) {
				$uids[] = $uid;
			}
		}

		$entries = array();

		foreach ( $uids as $uid ) {
			$profile     = WPCPM_Tutor_Memory::get_profile( $uid );
			$summaries   = WPCPM_Tutor_Memory::summaries( $uid );
			$has_profile = false;

			foreach ( WPCPM_Tutor_Memory::PROFILE_KEYS as $key ) {
				if ( ! empty( $profile[ $key ] ) ) {
					$has_profile = true;
					break;
				}
			}

			if ( ! $has_profile && array() === $summaries ) {
				continue;
			}

			$entries[] = array(
				'user_id'     => $uid,
				'profile'     => $profile,
				'has_profile' => $has_profile,
				'summaries'   => $summaries,
			);
		}

		return $entries;
	}

	/**
	 * What the notes under a conversation are called, in their heading and in the head's link to them.
	 *
	 * @return string
	 */
	private static function memory_title(): string {
		return __( 'What the AI Mentor remembers about the student', 'wpcredits-program-manager' );
	}

	/**
	 * Draw the student's learner profile and daily summaries under the conversation, read-only, headed for the
	 * Administrator who reads them. Uses the same shared-account flag as the transcript's From column.
	 *
	 * @param array $entries         Memory entries returned by `memory_entries()`.
	 * @param bool  $shared_accounts Whether more than one account appears across transcript or memory.
	 */
	private static function render_memory( array $entries, bool $shared_accounts ) {
		if ( array() === $entries ) {
			return;
		}

		$headings = WPCPM_Tutor_Memory::headings_about();

		echo '<section class="wpcpm-tutor-memory" id="' . esc_attr( self::MEMORY_ID ) . '">';
		echo WPCPM_UI::heading( self::memory_title(), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		foreach ( $entries as $entry ) {
			echo '<div class="wpcpm-tutor-memory__account">';

			if ( $shared_accounts ) {
				printf(
					'<h4>%s</h4>',
					esc_html(
						sprintf(
							/* translators: %d: WordPress account ID. */
							__( 'Account #%d', 'wpcredits-program-manager' ),
							(int) $entry['user_id']
						)
					)
				);
			}

			if ( $entry['has_profile'] ) {
				echo '<div class="wpcpm-tutor-memory__profile">';

				foreach ( $headings as $key => $heading ) {
					if ( empty( $entry['profile'][ $key ] ) ) {
						continue;
					}

					echo '<h4>' . esc_html( $heading ) . '</h4><ul>';

					foreach ( $entry['profile'][ $key ] as $item ) {
						echo '<li>' . esc_html( $item ) . '</li>';
					}

					echo '</ul>';
				}

				echo '</div>';
			}

			if ( array() !== $entry['summaries'] ) {
				echo '<div class="wpcpm-tutor-memory__summaries">';
				echo '<h4>' . esc_html__( 'Session summaries', 'wpcredits-program-manager' ) . '</h4><ul>';

				foreach ( $entry['summaries'] as $summary ) {
					echo '<li><strong>' . esc_html( WPCPM_Tutor_Memory::format_day( (string) $summary['day'] ) ) . ':</strong> ' . esc_html( $summary['body'] ) . '</li>';
				}

				echo '</ul></div>';
			}

			echo '</div>';
		}

		echo '</section>';
	}

	/**
	 * What a row says, as markup: a student's or the AI Mentor's text with its line breaks (and the sources of a reply,
	 * numbered as its markers are), a tool call's name over its arguments and result as indented JSON.
	 *
	 * @param array $row One row of the store.
	 * @return string Escaped markup.
	 */
	private static function message_html( array $row ) {
		if ( WPCPM_Tutor_Store::ROLE_TOOL === $row['role'] ) {
			$decoded = json_decode( (string) $row['body'], true );
			$json    = is_array( $decoded ) ? wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : (string) $row['body'];

			return '<strong>' . esc_html( (string) $row['tool'] ) . '</strong><pre>' . esc_html( (string) $json ) . '</pre>';
		}

		// A pre, which core's `wptexturize()` skips, so a `--` or a `...` is shown as it was typed.
		$body  = WPCPM_Tutor_Store::ROLE_STUDENT === $row['role'] ? esc_html( (string) $row['body'] ) : WPCPM_Answer_Links::html( (string) $row['body'] );
		$html  = '<pre class="wpcpm-tutor__text">' . $body . '</pre>';
		$list  = '';
		$shown = 0;

		// Source i is the reply's marker [i]: one left out keeps the next at its own number.
		foreach ( array_values( (array) $row['sources'] ) as $index => $source ) {
			if ( ! is_array( $source ) || empty( $source['link'] ) || ! preg_match( '#^https?://#i', (string) $source['link'] ) ) {
				continue;
			}

			$number = $index + 1;
			$title  = ! empty( $source['title'] ) ? (string) $source['title'] : (string) $source['link'];
			$list  .= '<li' . ( ++$shown === $number ? '' : ' value="' . (int) $number . '"' ) . '><a href="' . esc_url( (string) $source['link'], array( 'http', 'https' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a>' . ( ! empty( $source['extract'] ) && is_string( $source['extract'] ) ? '<pre class="wpcpm-tutor__extract">' . esc_html( trim( $source['extract'] ) ) . '</pre>' : '' ) . '</li>';
		}

		return '' === $list ? $html : $html . '<ol>' . $list . '</ol>';
	}

	/**
	 * A role's label.
	 *
	 * @param string $role `student`, `mentor_ai` or `tool`.
	 * @return string
	 */
	private static function role_label( $role ) {
		if ( WPCPM_Tutor_Store::ROLE_MENTOR === $role ) {
			return __( 'AI Mentor', 'wpcredits-program-manager' );
		}

		return WPCPM_Tutor_Store::ROLE_TOOL === $role ? __( 'Tool call', 'wpcredits-program-manager' ) : __( 'Student', 'wpcredits-program-manager' );
	}

	/**
	 * A stored UTC time in the site's time zone and formats.
	 *
	 * @param string $gmt `Y-m-d H:i:s`, in UTC.
	 * @return string
	 */
	private static function when( $gmt ) {
		$time = strtotime( $gmt . ' UTC' );

		return false === $time ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
