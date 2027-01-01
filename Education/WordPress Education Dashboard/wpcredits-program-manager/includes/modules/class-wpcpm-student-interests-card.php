<?php
/**
 * Interest from students, a card on the Administrator Dashboard's Overview.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The students whose institution is not in the program yet and who would like to take part (1.123.140): what the wp-admin
 * Students screen's Interests tab held.
 *
 * The ones that wait are drawn whole, the one that waited longest first, because each is followed up by an email an
 * Administrator writes to the person the student names. The ones answered, contacted, closed or spam, are in a fold
 * with pages, the last sent first. Every press is one of `WPCPM_Student_Interests_Tab`'s, and comes back to the card.
 */
final class WPCPM_Student_Interests_Card {

	/** The card's key on Overview, and with `wpcpm-` its anchor. */
	const CARD = 'student-interests';

	/** The answered list's prefix for its page and its rows in the address (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_student_interests';

	/** The answered list's anchor. */
	const ANCHOR = 'wpcpm-student-interests-answered';

	/** The states that wait for an Administrator. */
	const OPEN = array( WPCPM_Student_Interest::STATE_NEW, WPCPM_Student_Interest::STATE_HELD );

	/** The states of the ones answered. */
	const ANSWERED = array( WPCPM_Student_Interest::STATE_CONTACTED, WPCPM_Student_Interest::STATE_CLOSED, WPCPM_Student_Interest::STATE_SPAM );

	/** Most interests that wait the card draws, before it says how many more there are. */
	const MAX = 50;

	/**
	 * Both lists, as the card draws them.
	 *
	 * @param callable|null $holds Whether a choice made on the page holds an interest, by its ID; null holds all.
	 * @return array{open: WP_Post[], open_total: int, answered: WP_Post[], answered_total: int, answered_open: bool, page: array, state: array}
	 */
	public static function read( ?callable $holds = null ): array {
		$open     = WPCPM_Student_Interest::in_states( self::OPEN, 0, 'ASC' );
		$answered = WPCPM_Student_Interest::in_states( self::ANSWERED );

		if ( null !== $holds ) {
			$held = static function ( WP_Post $post ) use ( $holds ): bool {
				return (bool) $holds( (int) $post->ID );
			};

			$open     = array_values( array_filter( $open, $held ) );
			$answered = array_values( array_filter( $answered, $held ) );
		}

		// The last answered first, whenever it was sent: the one just changed is where the reader looks for it.
		usort(
			$answered,
			static function ( WP_Post $a, WP_Post $b ): int {
				return self::changed( $b ) <=> self::changed( $a );
			}
		);

		$state = WPCPM_List_State::read( self::PREFIX, array( 'newest' ), 'newest', 'desc', null, get_current_user_id() );
		$page  = WPCPM_List_State::slice( $answered, $state );
		$rows  = $page['rows'];

		unset( $page['rows'] );

		return array(
			'open'           => array_slice( $open, 0, self::MAX ),
			'open_total'     => count( $open ),
			'answered'       => $rows,
			'answered_total' => count( $answered ),
			'answered_open'  => array() !== $rows && ( WPCPM_Request::id( self::PREFIX . '_page' ) > 0 || WPCPM_Request::id( self::PREFIX . '_rows' ) > 0 ),
			'page'           => $page,
			'state'          => $state,
		);
	}

	/**
	 * When an interest was answered, then when it was sent, for two that were answered at one time.
	 *
	 * @param WP_Post $post An answered interest.
	 * @return array{0: int, 1: string, 2: int}
	 */
	private static function changed( WP_Post $post ): array {
		$at = (int) get_post_meta( (int) $post->ID, WPCPM_Student_Interest::META_CHANGED, true );

		return array( $at > 0 ? $at : (int) strtotime( $post->post_date_gmt . ' UTC' ), (string) $post->post_date_gmt, (int) $post->ID );
	}

	/**
	 * Whether a choice of whose work holds an interest: by its country, since its institution is none of the program's.
	 *
	 * @param array $asked   `WPCPM_Work_Filter::asked()`.
	 * @param int   $post_id The interest.
	 * @return bool
	 */
	public static function held_by( array $asked, int $post_id ): bool {
		$post   = WPCPM_Student_Interest::interest( $post_id );
		$fields = null !== $post ? WPCPM_Student_Interest::fields_of( $post ) : array();

		return WPCPM_Work_Filter::holds_one( $asked, 0, WPCPM_Student_Interest::answer( $fields, 'country' ), WPCPM_Student_Interest::answer( $fields, 'country_name' ) );
	}

	/**
	 * The card.
	 *
	 * @param array $data `read()`.
	 */
	public static function render( array $data ): void {
		$total    = (int) $data['open_total'];
		$answered = (int) $data['answered_total'];
		$title    = __( 'Interest from students', 'wpcredits-program-manager' );

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'   => self::CARD,
					'title' => $title,
					'help'  => WPCPM_Guide_Jobs::link( 'student-interest', $title ),
					'count' => $total,
					'open'  => $total > 0 || ! empty( $data['answered_open'] ),
					/* translators: %s: how many things on the card wait for an Administrator's decision. */
					'state' => sprintf( _n( '%s waiting', '%s waiting', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) ),
				)
			)
		);

		self::render_lead( $total, $answered );

		foreach ( $data['open'] as $key => $post ) {
			self::render_item( $post, true, 0 === $key );
		}

		$more = $total - count( $data['open'] );

		if ( $more > 0 ) {
			/* translators: %s: how many students the card does not show yet. */
			echo WPCPM_UI::intro( sprintf( _n( '%s more is waiting; it is shown here as these are answered.', '%s more are waiting; they are shown here as these are answered.', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( array() !== $data['answered'] ) {
			self::render_answered( $data );
		}

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * What to do with the ones that wait, and the way to the ones answered, which stand under them.
	 *
	 * @param int $total    How many wait.
	 * @param int $answered How many are answered.
	 */
	private static function render_lead( int $total, int $answered ): void {
		if ( 0 === $total ) {
			echo WPCPM_UI::list_empty( __( 'No student is waiting for an answer.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$lead = esc_html__( 'Write to the person each student names, then press Mark as contacted. The student is sent nothing.', 'wpcredits-program-manager' );

		if ( $answered > 0 ) {
			/* translators: %s: how many students' interests are marked as contacted, closed or spam. */
			$words = sprintf( _n( 'See the %s contacted, closed or spam', 'See the %s contacted, closed or spam', $answered, 'wpcredits-program-manager' ), number_format_i18n( $answered ) );
			$lead .= ' <a href="#' . esc_attr( self::ANCHOR ) . '">' . esc_html( $words ) . '</a>';
		}

		echo WPCPM_UI::intro( '', 'muted', '', $lead ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * The ones answered, folded, a page at a time. The fold is open when the page was asked for one of its pages, and
	 * when it holds the one the last press was made on, which can be put back there.
	 *
	 * @param array $data `read()`.
	 */
	private static function render_answered( array $data ): void {
		$total = (int) $data['answered_total'];
		$named = array_filter( $data['answered'], array( __CLASS__, 'named' ) );
		$fold  = WPCPM_UI::inner_open(
			array(
				'title'  => __( 'Contacted, closed or spam', 'wpcredits-program-manager' ),
				'second' => number_format_i18n( $total ),
				'id'     => self::ANCHOR,
				'open'   => ! empty( $data['answered_open'] ) || array() !== $named,
			)
		);

		echo $fold . WPCPM_UI::intro( __( 'Put back to New returns one to the students waiting. The student is sent nothing.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::inner_open() and intro().

		foreach ( $data['answered'] as $post ) {
			self::render_item( $post, false, false );
		}

		if ( $total > min( WPCPM_List_State::SIZES ) ) {
			$base = add_query_arg( WPCPM_Administrators_Dashboard::ARG_CARD, self::CARD, (string) WPCPM_Administrators_Dashboard::page_url() );
			$kept = class_exists( 'WPCPM_Work_Filter' ) && WPCPM_Work_Filter::shown() ? WPCPM_Work_Filter::args( WPCPM_Work_Filter::asked() ) : array();

			// The page is always named: it is what keeps the fold open.
			$to = static function ( array $args ) use ( $base, $kept ): string {
				return WPCPM_List_State::address( $base, $kept + $args + array( self::PREFIX . '_page' => '1' ) ) . '#' . self::ANCHOR;
			};

			echo WPCPM_List_State::paging( __( 'Answered students, pages', 'wpcredits-program-manager' ), $data['state'], $data['page'], $to ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_List_State::paging().
		}

		echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * Whether the last press was made on an interest.
	 *
	 * @param WP_Post $post The interest.
	 * @return bool
	 */
	private static function named( WP_Post $post ): bool {
		return WPCPM_Dashboard_Card::names( 'wpcpm-' . self::CARD, (int) $post->ID );
	}

	/**
	 * One student as a line (1.123.145): one who waits says the name, how long, and New or Held for you; one answered
	 * the name, what became of it and the day. It opens on the interest (`render_body()`). Open are the first who waits
	 * and the one the last press was made on.
	 *
	 * @param WP_Post $post  The interest.
	 * @param bool    $waits Whether it waits for an answer.
	 * @param bool    $first Whether it is the first of the card.
	 */
	private static function render_item( WP_Post $post, bool $waits, bool $first ): void {
		$fields = WPCPM_Student_Interest::fields_of( $post );
		$state  = WPCPM_Student_Interest::state_of( $post );
		$held   = WPCPM_Student_Interest::STATE_HELD === $state;
		$line   = array(
			'name'  => self::name( $fields ),
			'state' => $held ? __( 'Held for you', 'wpcredits-program-manager' ) : WPCPM_Student_Interests_Tab::state_label( $state ),
			'open'  => $first || self::named( $post ),
		);
		$draw   = static function () use ( $post, $fields, $state ): void {
			self::render_body( $post, $fields, $state );
		};

		if ( ! $waits ) {
			WPCPM_Dashboard_Card::decided_item( $line + array( 'at' => self::changed( $post )[0] ), $draw );

			return;
		}

		WPCPM_Dashboard_Card::waiting_item(
			$line + array(
				'since' => (int) WPCPM_Student_Interest::created_of( $post ),
				'tone'  => $held ? 'amber' : '',
			),
			$draw
		);
	}

	/**
	 * What a student's line opens on: the reference, from where and since when, what the site noticed, the answers, the
	 * consent and the presses.
	 *
	 * @param WP_Post $post   The interest.
	 * @param array   $fields The answers.
	 * @param string  $state  Its state.
	 */
	private static function render_body( WP_Post $post, array $fields, string $state ): void {
		$name  = self::name( $fields );
		$texts = WPCPM_Student_Interests_Tab::signal_texts();
		$notes = array();

		foreach ( WPCPM_Student_Interest::signals_of( $post ) as $signal ) {
			$notes[] = $texts[ $signal ] ?? $signal;
		}

		$notes[] = WPCPM_Student_Interests_Tab::changed_line( $post );

		$out = WPCPM_UI::item_open( 'wpcpm-student-interest', 'wpcpm-student-interest-' . (int) $post->ID ) . WPCPM_UI::item_header(
			array(
				'name'  => WPCPM_Student_Interest::reference_of( $post ),
				'facts' => array_values(
					array_filter(
						array(
							WPCPM_Student_Interest::answer( $fields, 'institution' ),
							/* translators: %s: the day a form was sent. */
							sprintf( __( 'Sent %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( WPCPM_Student_Interest::created_of( $post ) ) ),
						)
					)
				),
			)
		);

		foreach ( array_filter( $notes ) as $note ) {
			$out .= WPCPM_UI::intro( $note, 'muted' );
		}

		$out .= self::answers( $fields, $name );
		$out .= WPCPM_UI::inner_open( array( 'title' => __( 'Consent', 'wpcredits-program-manager' ) ) ) . WPCPM_UI::intro( WPCPM_Student_Interests_Tab::consent_line( $post ) ) . WPCPM_UI::inner_close();

		echo $out . self::decide( $post, $state, $name ) . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, answers() and decide().
	}

	/**
	 * The student's name, in words when the interest holds none.
	 *
	 * @param array $fields The answers.
	 * @return string
	 */
	private static function name( array $fields ): string {
		$name = WPCPM_Student_Interest::answer( $fields, 'name' );

		return '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' );
	}

	/**
	 * The answers, the person to write to first and the student's own address last.
	 *
	 * @param array  $fields The answers.
	 * @param string $name   The student's name.
	 * @return string Escaped markup.
	 */
	private static function answers( array $fields, string $name ): string {
		list( $institution, $department, $representative, $internships, $anything ) = WPCPM_Student_Interests_Tab::answers( $fields );

		$representative[0] = __( 'Write to', 'wpcredits-program-manager' );
		$student           = array( __( 'The student\'s address', 'wpcredits-program-manager' ), WPCPM_Student_Interests_Tab::mailto( WPCPM_Student_Interest::answer( $fields, 'email' ) ) );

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
				/* translators: %s: a student's name. */
				'caption'  => sprintf( __( 'What %s wrote', 'wpcredits-program-manager' ), $name ),
			)
		);

		foreach ( array( $representative, $institution, $department, $internships, $anything, $student ) as $pair ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $pair[0] ) );
			$out .= '' === trim( $pair[1] ) ? WPCPM_UI::cell( $value, esc_html__( 'Not answered', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $value, $pair[1] );
			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The presses an interest's state allows, each coming back to the card.
	 *
	 * @param WP_Post $post  The interest.
	 * @param string  $state Its state.
	 * @param string  $name  The student's name.
	 * @return string Escaped markup.
	 */
	private static function decide( WP_Post $post, string $state, string $name ): string {
		$to      = static function ( string $next ) use ( $state ): bool {
			return WPCPM_Student_Interest::can_move( $state, $next );
		};
		$presses = array();

		if ( $to( WPCPM_Student_Interest::STATE_CONTACTED ) ) {
			$presses[] = array( WPCPM_Student_Interests_Tab::ACTION_CONTACTED, __( 'Mark as contacted', 'wpcredits-program-manager' ), 'primary', '' );
		}

		if ( $to( WPCPM_Student_Interest::STATE_CLOSED ) ) {
			$presses[] = array( WPCPM_Student_Interests_Tab::ACTION_CLOSE, __( 'Close', 'wpcredits-program-manager' ), 'secondary', '' );
		}

		if ( $to( WPCPM_Student_Interest::STATE_SPAM ) ) {
			$presses[] = array( WPCPM_Student_Interests_Tab::ACTION_SPAM, __( 'Mark as spam', 'wpcredits-program-manager' ), 'danger', '' );
		}

		// A held one waits here as a new one does, so putting it back to New would change its tag alone.
		if ( WPCPM_Student_Interest::STATE_HELD !== $state && $to( WPCPM_Student_Interest::STATE_NEW ) ) {
			$presses[] = array( WPCPM_Student_Interests_Tab::ACTION_RESTORE, __( 'Put back to New', 'wpcredits-program-manager' ), 'secondary', '' );
		}

		if ( WPCPM_Student_Interest::can_delete( $state ) ) {
			$presses[] = array( WPCPM_Student_Interests_Tab::ACTION_DELETE, __( 'Delete for good', 'wpcredits-program-manager' ), 'danger', WPCPM_Student_Interests_Tab::delete_question( $post ) );
		}

		$decisions = array();

		foreach ( $presses as list( $action, $label, $kind, $confirm ) ) {
			$decisions[] = array(
				'key'        => $action,
				'label'      => $label,
				'kind'       => $kind,
				'confirm'    => $confirm,
				'form_attrs' => array(
					'method'          => 'post',
					'action'          => admin_url( 'admin-post.php' ),
					'data-wpcpm-once' => true,
					'data-wpcpm-busy' => __( 'Working', 'wpcredits-program-manager' ),
				),
				'hidden'     => static function () use ( $post, $action ): void {
					echo WPCPM_UI::nonce( $action . '_' . (int) $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
					printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
					printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( WPCPM_Student_Interests_Tab::FIELD_INTEREST ), (int) $post->ID );
					WPCPM_Return::field( WPCPM_Return::DASHBOARD, self::CARD, (int) $post->ID );
				},
			);
		}

		return array() === $decisions ? '' : WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-interest-' . (int) $post->ID,
				'side'      => 'front',
				'context'   => $name,
				'waits'     => in_array( $state, array( WPCPM_Student_Interest::STATE_NEW, WPCPM_Student_Interest::STATE_HELD ), true ),
				'decisions' => $decisions,
			)
		);
	}
}
