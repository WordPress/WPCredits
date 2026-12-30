<?php
/**
 * Partnerships: selecting several schools and changing them at once, on the screen.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The boxes and the bar over the list, the page to read before the change is saved, what a press says, and the changes of
 * the last 30 days with their Undo. What is saved, and how, is `WPCPM_Institution_Talks_Bulk`'s.
 *
 * Every form carries the list's own choices, so each answer comes back to the list it was asked from. The bar works
 * without the script: Select all is a link that opens the list with its schools selected.
 */
final class WPCPM_Institution_Talks_Bulk_View {

	/** The admin-post actions, and the actions of their nonces (the last two with what they are for). */
	const ACTION_REVIEW = 'wpcpm_talks_bulk_review';
	const ACTION_APPLY  = 'wpcpm_talks_bulk_apply';
	const ACTION_UNDO   = 'wpcpm_talks_bulk_undo';

	/** The page to read before a draft is saved, by the draft's id. */
	const ARG_REVIEW = 'wpcpm_talks_review';

	/** The list with a draft's schools selected again, by its id: the way back from its page. */
	const ARG_BACK = 'wpcpm_talks_back';

	/** The list with all it found selected, and the bar's two fields as they were. */
	const ARG_ALL = 'wpcpm_talks_all';
	const ARG_TO  = 'wpcpm_talks_to';
	const ARG_ON  = 'wpcpm_talks_on';

	/** The page of the list of changes. */
	const ARG_PAGE = 'wpcpm_talks_changes';

	/** The bar's form, its id, which each row's box names. */
	const FORM = 'wpcpm-talks-bulk';

	/** The boxes' field, a list of keys. */
	const FIELD = 'wpcpm_schools';

	/** The flash of an outcome, and that of a refusal with what was chosen. */
	const FLASH = 'talks_bulk';
	const KEPT  = 'talks_bulk_kept';

	/** The list of changes, its anchor. */
	const CHANGES_ID = 'wpcpm-talks-changes';

	/** The most schools the page to confirm on lists with its two buttons under them alone. */
	const LONG = 10;

	/** How many schools a sentence names before it says how many more. */
	const NAMED = 5;

	/**
	 * What is selected and chosen on the page being drawn: `assigned`, `follow_up` and `text` (a refusal, or '').
	 *
	 * @var array
	 */
	private static $bar = array();

	/**
	 * Hook the three presses.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_REVIEW, array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_post_' . self::ACTION_APPLY, array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_' . self::ACTION_UNDO, array( __CLASS__, 'handle_undo' ) );
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The schools the list draws selected: those of a press that was refused, of a draft gone back from, or all of them.
	 *
	 * @param array[] $rows      The schools the list found, in the order it draws them.
	 * @param int     $viewer_id The viewer.
	 * @return string[] Keys.
	 */
	public static function ticked( array $rows, $viewer_id ): array {
		$kept      = WPCPM_Flash::take( self::KEPT );
		$draft     = WPCPM_Institution_Talks_Bulk::drafted( self::asked( self::ARG_BACK ), $viewer_id );
		$keys      = array();
		self::$bar = array(
			'assigned'  => self::asked( self::ARG_TO ),
			'follow_up' => self::asked( self::ARG_ON ),
			'text'      => '',
		);

		if ( is_array( $kept ) && isset( $kept['keys'], $kept['assigned'], $kept['follow_up'], $kept['text'] ) ) {
			self::$bar = $kept;
			$keys      = (array) $kept['keys'];
		} elseif ( null !== $draft ) {
			self::$bar = array_map( 'strval', $draft['to'] ) + array(
				'assigned'  => '',
				'follow_up' => '',
				'text'      => '',
			);
			$keys      = array_keys( $draft['rows'] );
		} elseif ( '' !== self::asked( self::ARG_ALL ) ) {
			return array_slice( self::open_keys( $rows ), 0, WPCPM_Institution_Talks_Bulk::MAX );
		}

		return array_values( array_intersect( self::open_keys( $rows ), array_map( 'strval', $keys ) ) );
	}

	/**
	 * The keys of the schools that can be selected: a closed lead cannot.
	 *
	 * @param array[] $rows `WPCPM_Institution_Talks::facts()` of each.
	 * @return string[]
	 */
	private static function open_keys( array $rows ): array {
		$keys = array();

		foreach ( $rows as $one ) {
			if ( empty( $one['closed'] ) ) {
				$keys[] = (string) $one['key'];
			}
		}

		return $keys;
	}

	/**
	 * A row's box.
	 *
	 * @param array  $one  `WPCPM_Institution_Talks::facts()`.
	 * @param string $name The school's name as the row says it.
	 * @param bool   $on   Whether it is selected.
	 * @return string Escaped markup.
	 */
	public static function box( array $one, $name, $on ): string {
		return WPCPM_UI::pick(
			array(
				'form'  => self::FORM,
				'name'  => self::FIELD,
				'value' => (string) $one['key'],
				/* translators: %s: a school's name. What a screen reader says for the box that selects it. */
				'label' => sprintf( __( 'Select %s', 'wpcredits-program-manager' ), $name ),
				'on'    => $on,
				'off'   => ! empty( $one['closed'] ),
			)
		);
	}

	/**
	 * The bar over the list. No school that can be selected, no bar.
	 *
	 * @param array[]  $rows      The schools the list found.
	 * @param string[] $ticked    `ticked()`.
	 * @param string   $address      The list's address.
	 * @param int      $viewer_id The viewer, first among the Administrators, as You.
	 */
	public static function render_bar( array $rows, array $ticked, $address, $viewer_id ) {
		$total = count( self::open_keys( $rows ) );

		if ( $total < 1 ) {
			return;
		}

		$most   = WPCPM_Institution_Talks_Bulk::MAX;
		$admins = array(
			''               => __( 'Keep as it is', 'wpcredits-program-manager' ),
			(int) $viewer_id => __( 'You', 'wpcredits-program-manager' ),
		);

		foreach ( WPCPM_Institution_Assignment::choices() as $account => $name ) {
			if ( (int) $account !== (int) $viewer_id ) {
				$admins[ (int) $account ] = (string) $name;
			}
		}

		$admins['0'] = __( 'Nobody', 'wpcredits-program-manager' );
		$all_label   = $total > $most
			/* translators: 1: the most schools one change takes, 2: how many the list found. */
			? sprintf( __( 'Select the first %1$s of %2$s', 'wpcredits-program-manager' ), number_format_i18n( $most ), number_format_i18n( $total ) )
			/* translators: %s: how many schools the list found, 1 or more. The same words stand for every number. */
			: sprintf( __( 'Select all %s found', 'wpcredits-program-manager' ), number_format_i18n( $total ) );

		$bar = WPCPM_UI::pick_bar(
			array(
				'id'        => self::FORM,
				'action'    => admin_url( 'admin-post.php' ),
				'label'     => __( 'Change several schools at once', 'wpcredits-program-manager' ),
				'hint'      => __( 'Select them in the list below.', 'wpcredits-program-manager' ),
				'next'      => __( 'Choose a change, then check it before saving.', 'wpcredits-program-manager' ),
				'hidden'    => self::hidden( self::ACTION_REVIEW, self::ACTION_REVIEW, $address ),
				'message'   => '' !== self::$bar['text'] ? WPCPM_Dashboard_Card::message( 'error', self::$bar['text'], 'wpcpm-talks__message' ) : '',
				'on'        => count( $ticked ),
				'total'     => $total,
				'most'      => $most,
				'all'       => WPCPM_List_State::address( $address, array( self::ARG_ALL => '1' ) ) . '#' . self::FORM,
				'none'      => $address . '#' . self::FORM,
				'all_label' => $all_label,
				'button'    => __( 'Change selected schools', 'wpcredits-program-manager' ),
				'fields'    => array(
					array(
						'type'    => 'select',
						'id'      => 'wpcpm-talks-bulk-assigned',
						'name'    => 'assigned',
						'label'   => __( 'New Administrator', 'wpcredits-program-manager' ),
						'options' => $admins,
						'value'   => (string) self::$bar['assigned'],
						'data'    => array( 'wpcpm-carry' => self::ARG_TO ),
					),
					array(
						'type'  => 'date',
						'id'    => 'wpcpm-talks-bulk-follow-up',
						'name'  => 'follow_up',
						'label' => __( 'New follow-up date', 'wpcredits-program-manager' ),
						'value' => (string) self::$bar['follow_up'],
						'data'  => array( 'wpcpm-carry' => self::ARG_ON ),
					),
				),
			)
		);

		echo $bar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
	}

	/**
	 * After the schools, the way back to the bar on a phone. No bar, no way to it.
	 *
	 * @param array[] $rows The schools' facts, as listed.
	 */
	public static function render_jump( array $rows ) {
		if ( array() === self::open_keys( $rows ) ) {
			return;
		}

		$jump = WPCPM_UI::pick_jump(
			array(
				'id'    => self::FORM,
				'label' => __( 'Choose what to change', 'wpcredits-program-manager' ),
			)
		);

		echo $jump; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
	}

	/**
	 * What a form of this view posts besides its fields: the action, its nonce and the list's own choices.
	 *
	 * @param string $action The admin-post action.
	 * @param string $nonce  The nonce's action.
	 * @param string $address   The list's address.
	 * @return string Escaped markup.
	 */
	private static function hidden( $action, $nonce, $address ): string {
		return sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) ) . WPCPM_UI::nonce( $nonce, '_wpnonce', false ) . WPCPM_UI::hidden_fields( $address, array() );
	}

	/*
	 * The page to read before the change is saved
	 * --------------------------------------------------------------------
	 */

	/**
	 * Draw the page of the draft the address names, in the list's place.
	 *
	 * @param string $address   The list's address.
	 * @param string $page_name The page's H1, escaped, or ''.
	 * @param int    $viewer_id The viewer.
	 * @return bool False when the address names none, or one that is gone: the list is drawn, and says so.
	 */
	public static function render_review( $address, $page_name, $viewer_id ): bool {
		$id    = self::asked( self::ARG_REVIEW );
		$draft = WPCPM_Institution_Talks_Bulk::drafted( $id, $viewer_id );

		if ( null === $draft ) {
			return false;
		}

		$same = array_filter( wp_list_pluck( $draft['rows'], 'same' ) );
		$rows = array_diff_key( $draft['rows'], $same );
		$n    = count( $rows );
		$new  = array();

		if ( isset( $draft['to']['assigned'] ) ) {
			/* translators: %s: an Administrator's name, or "Nobody". */
			$new[] = sprintf( __( 'New Administrator: %s', 'wpcredits-program-manager' ), 0 === (int) $draft['to']['assigned'] ? __( 'Nobody', 'wpcredits-program-manager' ) : self::who( (int) $draft['to']['assigned'], $viewer_id ) );
		}

		if ( isset( $draft['to']['follow_up'] ) ) {
			/* translators: %s: a day. */
			$new[] = sprintf( __( 'New follow-up date: %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $draft['to']['follow_up'] ) );
		}

		$title = $n > 0
			/* translators: %s: how many schools. */
			? sprintf( _n( 'Change %s school?', 'Change %s schools?', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) )
			: __( 'Nothing to change', 'wpcredits-program-manager' );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . $page_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page_name().
		printf( '<p class="wpcpm-head__title">%1$s</p><p class="wpcpm-head__lede">%2$s</p>', esc_html( $title ), esc_html( implode( '. ', $new ) . '.' ) );

		if ( $n > 0 ) {
			$yet = empty( $draft['rest'] ) ? __( 'Nothing is saved yet, and nobody gets an email about it.', 'wpcredits-program-manager' ) : __( 'These are not saved yet, and nobody gets an email about them.', 'wpcredits-program-manager' );

			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( $yet ) );
		}

		echo '</div></header>';

		// What the press before this one did, when it ran out of time: this page is what it left.
		self::render_said( $address );

		$have = array_values( wp_list_pluck( array_intersect_key( $draft['rows'], $same ), 'name' ) );

		// Over the table, so that nobody counts its rows and misses one.
		if ( 0 === $n ) {
			$left = __( 'Every school you selected has this already. There is nothing to change.', 'wpcredits-program-manager' );
		} elseif ( array() !== $same ) {
			$left = sprintf(
				/* translators: 1: how many schools, 2: how many were selected, 3: the names of the first, with commas. */
				_n( '%1$s of the %2$s schools you selected has this already, so nothing changes for it: %3$s.', '%1$s of the %2$s schools you selected have this already, so nothing changes for them: %3$s.', count( $same ), 'wpcredits-program-manager' ),
				number_format_i18n( count( $same ) ),
				number_format_i18n( count( $draft['rows'] ) ),
				self::some( $have )
			);
		} else {
			$left = '';
		}

		if ( '' !== $left ) {
			/* translators: %s: how many schools, 6 or more. */
			$title = sprintf( __( 'The %s schools that have this already', 'wpcredits-program-manager' ), number_format_i18n( count( $have ) ) );

			echo '<div class="wpcpm-talks-view__same">' . WPCPM_UI::note( $left ) . ( $n > 0 ? self::every( $have, $title ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		$back = WPCPM_UI::button(
			array(
				'label' => __( 'Go back', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => WPCPM_List_State::address( $address, array( self::ARG_BACK => $id ) ) . '#' . self::FORM,
				'side'  => 'front',
			)
		);

		if ( 0 === $n ) {
			echo WPCPM_UI::actions( array( $back ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return true;
		}

		$press = WPCPM_UI::button(
			array(
				'label' => __( 'Save the change', 'wpcredits-program-manager' ),
				'type'  => 'submit',
				'side'  => 'front',
			)
		);

		$press = WPCPM_UI::actions( array( $press, $back ) );

		// A long list has the two buttons over it as well: nobody scrolls past a hundred schools to save.
		printf(
			'<form method="post" action="%1$s" class="wpcpm-talks-view__confirm" data-wpcpm-once data-wpcpm-busy="%2$s">%3$s<input type="hidden" name="draft" value="%4$s" />%5$s%6$s%7$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Changing', 'wpcredits-program-manager' ),
			self::hidden( self::ACTION_APPLY, self::ACTION_APPLY . '_' . $id, $address ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
			esc_attr( $id ),
			$n > self::LONG ? $press : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			self::table( $rows, $draft['to'], $viewer_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			$press // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		);

		return true;
	}

	/**
	 * The review's table: each school, what it has now and what it will have.
	 *
	 * @param array[] $rows      The draft's rows that change.
	 * @param array   $to        The values chosen.
	 * @param int     $viewer_id The viewer.
	 * @return string Escaped markup.
	 */
	private static function table( array $rows, array $to, $viewer_id ): string {
		$school = array(
			'key'    => 'school',
			'label'  => __( 'School', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$now    = array(
			'key'   => 'now',
			'label' => __( 'Now', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$after  = array(
			'key'   => 'after',
			'label' => __( 'After', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$out    = WPCPM_UI::table_open( array( $school, $now, $after ), array( 'label' => __( 'The schools that change', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $school, WPCPM_UI::breakable( (string) $row['name'] ) )
				. WPCPM_UI::cell( $now, self::values( $row['from'], $viewer_id ) )
				. WPCPM_UI::cell( $after, self::values( $to, $viewer_id ) )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * A school's values in a cell: the Administrator, then the follow-up date, whichever the change holds.
	 *
	 * @param array $values Field => value.
	 * @param int   $viewer_id The viewer.
	 * @return string Escaped markup.
	 */
	private static function values( array $values, $viewer_id ): string {
		$out = array();

		if ( isset( $values['assigned'] ) ) {
			$out[] = self::who( (int) $values['assigned'], $viewer_id );
		}

		if ( isset( $values['follow_up'] ) ) {
			$day   = WPCPM_Dates::day( (string) $values['follow_up'] );
			$out[] = '' !== $day ? $day : __( 'No follow-up date', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::breakable( $out[0] ) . ( isset( $out[1] ) ? WPCPM_UI::cell_sub( $out[1] ) : '' );
	}

	/**
	 * An Administrator as the view names them.
	 *
	 * @param int $account   The account; 0 for nobody.
	 * @param int $viewer_id The viewer.
	 * @return string
	 */
	private static function who( $account, $viewer_id ): string {
		if ( $account < 1 ) {
			return __( 'Not assigned', 'wpcredits-program-manager' );
		}

		return (int) $viewer_id === $account ? __( 'You', 'wpcredits-program-manager' ) : (string) WPCPM_Institution_Assignment::label( $account );
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * Change selected schools: keep the draft and open the page to confirm it on; or back at the bar with why not, and what was chosen.
	 */
	public static function handle_review() {
		check_admin_referer( self::ACTION_REVIEW );
		self::refuse_unless_allowed();

		$keys  = WPCPM_Request::posted_list( self::FIELD, '/^(rec[A-Za-z0-9]{14}|lead-\d+)\z/' );
		$to    = array(
			'assigned'  => WPCPM_Request::posted_text( 'assigned' ),
			'follow_up' => WPCPM_Request::posted_text( 'follow_up' ),
		);
		$draft = WPCPM_Institution_Talks_Bulk::draft( $keys, $to, get_current_user_id() );

		if ( is_wp_error( $draft ) ) {
			WPCPM_Flash::set(
				self::KEPT,
				$to + array(
					'keys' => $keys,
					'text' => $draft->get_error_message(),
				)
			);

			self::leave( array(), self::FORM );
		}

		self::leave( array( self::ARG_REVIEW => $draft['id'] ) );
	}

	/**
	 * Change the schools of a draft.
	 */
	public static function handle_apply() {
		$id = WPCPM_Request::posted_text( 'draft' );

		check_admin_referer( self::ACTION_APPLY . '_' . $id );
		self::refuse_unless_allowed();

		$done = WPCPM_Institution_Talks_Bulk::apply( $id, get_current_user_id() );

		if ( is_wp_error( $done ) ) {
			self::say( 'error', array( $done->get_error_message() ) );
			self::leave();
		}

		self::say_applied( $done );
	}

	/**
	 * Say what a press changed, and go back to the list; or on to the page of the schools it had no time for.
	 *
	 * @param array $done `WPCPM_Institution_Talks_Bulk::apply()`'s.
	 */
	private static function say_applied( array $done ) {
		$n    = count( $done['changed'] );
		$said = array(
			/* translators: %s: how many schools. */
			$n > 0 ? sprintf( _n( '%s school changed.', '%s schools changed.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) ) : __( 'No school was changed.', 'wpcredits-program-manager' ),
		);
		$why  = array();

		foreach ( $done['skipped'] as $key => $reason ) {
			$why[ $reason ][] = $done['names'][ $key ];
		}

		if ( isset( $why['changed'] ) ) {
			/* translators: %s: the names of the schools, with commas. */
			$said[] = sprintf( _n( 'Not changed, because somebody else changed it in the meantime: %s.', 'Not changed, because somebody else changed them in the meantime: %s.', count( $why['changed'] ), 'wpcredits-program-manager' ), implode( ', ', $why['changed'] ) );
		}

		if ( isset( $why['busy'] ) ) {
			/* translators: %s: the names of the schools, with commas. */
			$said[] = sprintf( _n( 'Not changed, because somebody else was saving it at that moment: %s.', 'Not changed, because somebody else was saving them at that moment: %s.', count( $why['busy'] ), 'wpcredits-program-manager' ), implode( ', ', $why['busy'] ) );
		}

		if ( isset( $why['gone'] ) ) {
			/* translators: %s: the names of the schools, with commas. */
			$said[] = sprintf( __( 'Not in Partnerships any more: %s.', 'wpcredits-program-manager' ), implode( ', ', $why['gone'] ) );
		}

		$tone = $n < 1 ? 'error' : ( 1 === count( $said ) && array() === $done['refused'] ? 'success' : 'warning' );
		$said = array_merge( $said, self::refused( $done ) );

		if ( $n > 0 && ! empty( $done['later'] ) ) {
			$said[] = __( 'The schools changed before them have an Undo of their own, under Changes to several schools.', 'wpcredits-program-manager' );
		}

		if ( $done['to_do'] > 0 ) {
			$tone   = 'success' === $tone ? 'info' : $tone;
			$said[] = self::to_do( $done['to_do'], __( 'Save the change', 'wpcredits-program-manager' ) );
		}

		self::say( $tone, $said, (int) $done['post'] );
		self::leave( $done['to_do'] > 0 ? array( self::ARG_REVIEW => $done['next'] ) : array() );
	}

	/**
	 * How many schools a press had no time for, and what goes on with them.
	 *
	 * @param int    $n      How many, 1 or more.
	 * @param string $button The button to press again.
	 * @return string
	 */
	private static function to_do( $n, $button ): string {
		/* translators: 1: how many schools, 2: the button that goes on, "Save the change" or "Undo". */
		return sprintf( _n( '%1$s school is still to do. Press %2$s to go on.', '%1$s schools are still to do. Press %2$s to go on.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), $button );
	}

	/**
	 * Undo a change.
	 */
	public static function handle_undo() {
		$post_id = WPCPM_Request::posted_id( 'change' );

		check_admin_referer( self::ACTION_UNDO . '_' . $post_id );
		self::refuse_unless_allowed();

		$undone = WPCPM_Institution_Talks_Bulk::undo( $post_id, get_current_user_id() );

		if ( is_wp_error( $undone ) ) {
			self::say( 'error', array( $undone->get_error_message() ) );
			self::leave();
		}

		self::say_undone( $undone, $post_id );
	}

	/**
	 * Say what an Undo put back, and go back to the list.
	 *
	 * @param array $undone  `WPCPM_Institution_Talks_Bulk::undo()`'s.
	 * @param int   $post_id The change.
	 */
	private static function say_undone( array $undone, $post_id ) {
		$n    = count( $undone['undone'] );
		$left = $undone['left'];
		$said = array(
			/* translators: %s: how many schools. */
			$n > 0 ? sprintf( _n( 'Undone: %s school has its old value back.', 'Undone: %s schools have their old values back.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) ) : __( 'No school was changed back.', 'wpcredits-program-manager' ),
		);

		if ( array() !== $left ) {
			$names = implode( ', ', array_intersect_key( $undone['names'], array_flip( $left ) ) );
			/* translators: %s: the names of the schools, with commas. */
			$said[] = sprintf( _n( 'Left as it is, because somebody changed it since: %s.', 'Left as they are, because somebody changed them since: %s.', count( $left ), 'wpcredits-program-manager' ), $names );
		}

		if ( array() !== $undone['busy'] ) {
			$names = implode( ', ', array_intersect_key( $undone['names'], array_flip( $undone['busy'] ) ) );
			/* translators: %s: the names of the schools, with commas. */
			$said[] = sprintf( __( 'Not changed back yet, because somebody is saving it at this moment: %s. Press Undo again in a minute.', 'wpcredits-program-manager' ), $names );
		}

		$tone = 1 === count( $said ) && $n > 0 && array() === $undone['refused'] ? 'success' : 'warning';
		$said = array_merge( $said, self::refused( $undone ) );

		if ( $undone['to_do'] > 0 ) {
			$tone   = 'success' === $tone ? 'info' : $tone;
			$said[] = self::to_do( $undone['to_do'], __( 'Undo', 'wpcredits-program-manager' ) );
		}

		self::say( $tone, $said, $undone['to_do'] > 0 ? (int) $post_id : 0 );
		self::leave();
	}

	/**
	 * Why a school's own card refused a value, a sentence a school.
	 *
	 * @param array $answer `WPCPM_Institution_Talks_Bulk::apply()`'s or `undo()`'s.
	 * @return string[]
	 */
	private static function refused( array $answer ): array {
		$out = array();

		foreach ( $answer['refused'] as $key => $why ) {
			/* translators: 1: a school's name, 2: a sentence that says why a value of it was not saved. */
			$out[] = sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $answer['names'][ $key ], $why );
		}

		return $out;
	}

	/**
	 * Only who manages the program, and only while the site keeps the record of institutions.
	 */
	private static function refuse_unless_allowed() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_Institution_Talks_View::shown() ) {
			wp_die( esc_html__( 'Partnerships are listed here only once the site keeps the record of institutions.', 'wpcredits-program-manager' ), 403 );
		}
	}

	/**
	 * Keep an outcome for the page the press comes back to.
	 *
	 * @param string   $tone    The message's tone.
	 * @param string[] $said    Its sentences.
	 * @param int      $post_id The change that can be undone beside it, or 0.
	 */
	private static function say( $tone, array $said, $post_id = 0 ) {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'tone' => $tone,
				'text' => implode( ' ', $said ),
				'undo' => (int) $post_id,
			)
		);
	}

	/**
	 * Back to the list a form was pressed on.
	 *
	 * @param array  $args   What to add to its address.
	 * @param string $anchor Where on the page, or ''.
	 */
	private static function leave( array $args = array(), $anchor = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The handler has verified the nonce; each value is cleaned in choices_of().
		$choices = WPCPM_Institution_Talks_View::choices_of( wp_unslash( $_POST ) );
		$address = WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Talks::VIEW_TALKS ), $choices + $args );

		wp_safe_redirect( $address . ( '' !== $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/*
	 * What was done
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the last press did, once, with Undo beside it; or that the review the address names is gone.
	 *
	 * @param string $address The list's address.
	 */
	public static function render_outcome( $address ) {
		if ( ! self::render_said( $address ) && '' !== self::asked( self::ARG_REVIEW ) ) {
			echo WPCPM_Dashboard_Card::message( 'error', WPCPM_Institution_Talks_Bulk::gone()->get_error_message(), 'wpcpm-talks__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * What the last press did, once, with Undo beside it.
	 *
	 * @param string $address The list's address.
	 * @return bool Whether there was one to say.
	 */
	private static function render_said( $address ): bool {
		$flash = WPCPM_Flash::take( self::FLASH );

		if ( ! is_array( $flash ) || ! isset( $flash['tone'], $flash['text'], $flash['undo'] ) ) {
			return false;
		}

		$message = WPCPM_Dashboard_Card::message( (string) $flash['tone'], (string) $flash['text'], 'wpcpm-talks__message' );

		echo $flash['undo'] > 0 ? WPCPM_UI::outcome( $message, self::undo_form( (int) $flash['undo'], $address ) ) : $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message() and in undo_form().

		return true;
	}

	/**
	 * The press that undoes a change.
	 *
	 * @param int    $post_id The change.
	 * @param string $address The list's address.
	 * @return string Escaped markup.
	 */
	private static function undo_form( $post_id, $address ): string {
		return sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">%3$s<input type="hidden" name="change" value="%4$d" />%5$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Undoing', 'wpcredits-program-manager' ),
			self::hidden( self::ACTION_UNDO, self::ACTION_UNDO . '_' . $post_id, $address ),
			$post_id,
			WPCPM_UI::button(
				array(
					'label' => __( 'Undo', 'wpcredits-program-manager' ),
					'kind'  => 'secondary',
					'type'  => 'submit',
				)
			)
		);
	}

	/**
	 * Changes to several schools: a fold at the list's foot with every change of the last 30 days, newest first. None, no
	 * fold.
	 *
	 * @param string $address   The list's address.
	 * @param int    $viewer_id The viewer.
	 */
	public static function render_changes( $address, $viewer_id ) {
		$total = WPCPM_Institution_Talks_Bulk::count();

		if ( $total < 1 ) {
			return;
		}

		$size  = WPCPM_Institution_Talks_Bulk::SHOWN;
		$pages = (int) ceil( $total / $size );
		$asked = self::asked( self::ARG_PAGE );
		$page  = min( $pages, max( 1, (int) $asked ) );
		$to    = static function ( $n ) use ( $address ) {
			return WPCPM_List_State::address( $address, array( self::ARG_PAGE => (string) $n ) ) . '#' . self::CHANGES_ID;
		};
		$head  = WPCPM_UI::fold_head(
			array(
				'size'   => 'card',
				'title'  => __( 'Changes to several schools', 'wpcredits-program-manager' ),
				/* translators: %s: how many changes. */
				'phrase' => sprintf( _n( '%s change in the last 30 days', '%s changes in the last 30 days', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) ),
			)
		);

		printf( '<section class="wpcpm-ui-fold-card" id="%1$s"><details class="wpcpm-ui-fold"%2$s><summary class="wpcpm-ui-fold__head">', esc_attr( self::CHANGES_ID ), '' !== $asked ? ' open' : '' );
		echo $head . '</summary><div class="wpcpm-ui-fold__body">' . WPCPM_UI::list_open(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_head().

		foreach ( WPCPM_Institution_Talks_Bulk::changes( $page ) as $one ) {
			echo self::change_row( $one, $address, $viewer_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row().
		}

		echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

		if ( $pages > 1 ) {
			$steps = WPCPM_UI::paging(
				array(
					'label' => __( 'Changes to several schools, pages', 'wpcredits-program-manager' ),
					'from'  => ( $page - 1 ) * $size + 1,
					'to'    => min( $total, $page * $size ),
					'total' => $total,
					'page'  => $page,
					'pages' => $pages,
					'hrefs' => array(
						'first' => $page > 1 ? $to( 1 ) : '',
						'prev'  => $page > 1 ? $to( $page - 1 ) : '',
						'next'  => $page < $pages ? $to( $page + 1 ) : '',
						'last'  => $page < $pages ? $to( $pages ) : '',
					),
				)
			);

			echo $steps; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
		}

		echo '</div></details></section>';
	}

	/**
	 * One change of the list: how many schools and what, who and when, and Undo or who undid it.
	 *
	 * @param array  $one       `WPCPM_Institution_Talks_Bulk::one()`.
	 * @param string $address   The list's address.
	 * @param int    $viewer_id The viewer.
	 * @return string Escaped markup.
	 */
	private static function change_row( array $one, $address, $viewer_id ): string {
		$what = array();

		if ( isset( $one['to']['assigned'] ) ) {
			$what[] = 0 === (int) $one['to']['assigned']
				? __( 'no Administrator', 'wpcredits-program-manager' )
				/* translators: %s: an Administrator's name. */
				: sprintf( __( 'Administrator %s', 'wpcredits-program-manager' ), (string) WPCPM_Institution_Assignment::label( (int) $one['to']['assigned'] ) );
		}

		if ( isset( $one['to']['follow_up'] ) ) {
			/* translators: %s: a day. */
			$what[] = sprintf( __( 'follow-up date %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( (string) $one['to']['follow_up'] ) );
		}

		$facts = array(
			(int) $viewer_id === $one['by']
				? __( 'By you', 'wpcredits-program-manager' )
				/* translators: %s: a person's name. */
				: sprintf( __( 'By %s', 'wpcredits-program-manager' ), (string) WPCPM_Institution_Assignment::label( $one['by'] ) ),
			WPCPM_Dates::moment( $one['at'] ),
		);

		if ( null !== $one['undone'] ) {
			$facts[] = (int) $viewer_id === (int) $one['undone']['by']
				? __( 'Undone by you', 'wpcredits-program-manager' )
				/* translators: %s: a person's name. */
				: sprintf( __( 'Undone by %s', 'wpcredits-program-manager' ), (string) WPCPM_Institution_Assignment::label( (int) $one['undone']['by'] ) );
		}

		return WPCPM_UI::row(
			array(
				'name'    => sprintf(
					/* translators: 1: how many schools, 2: what they were given, as "Administrator Example Name, follow-up date 15 December 2026". */
					_n( '%1$s school: %2$s', '%1$s schools: %2$s', $one['count'], 'wpcredits-program-manager' ),
					number_format_i18n( $one['count'] ),
					implode( ', ', $what )
				),
				'facts'   => $facts,
				'actions' => null === $one['undone'] ? array( self::undo_form( $one['id'], $address ) ) : array(),
				'more'    => self::schools( $one['rows'] ),
			)
		);
	}

	/**
	 * The names of a change's schools, so that nobody undoes the wrong change: all of them up to five, else the first
	 * five, how many more, and every one in a fold.
	 *
	 * @param array[] $rows The change's schools, each with its `name`.
	 * @return string Escaped markup.
	 */
	public static function schools( array $rows ): string {
		$names = array_values( wp_list_pluck( $rows, 'name' ) );

		/* translators: %s: how many schools, 6 or more. */
		$title = sprintf( __( 'All %s schools', 'wpcredits-program-manager' ), number_format_i18n( count( $names ) ) );

		return WPCPM_UI::note( self::some( $names ) ) . self::every( $names, $title );
	}

	/**
	 * Every name of a list that `some()` cuts short, in a fold; '' for one it names whole.
	 *
	 * @param string[] $names The names, as a list.
	 * @param string   $title The fold's title.
	 * @return string Escaped markup.
	 */
	private static function every( array $names, string $title ): string {
		if ( count( $names ) <= self::NAMED ) {
			return '';
		}

		return WPCPM_UI::inner_open( array( 'title' => $title ) ) . WPCPM_UI::note( implode( ', ', $names ) ) . WPCPM_UI::inner_close();
	}

	/**
	 * Some schools by name, with commas: all of them up to `NAMED`, else the first ones and how many more.
	 *
	 * @param string[] $names The names, as a list.
	 * @return string
	 */
	private static function some( array $names ): string {
		$more = count( $names ) - self::NAMED;

		if ( $more < 1 ) {
			return implode( ', ', $names );
		}

		/* translators: 1: five schools' names, with commas, 2: how many more there are, 1 or more. */
		return sprintf( __( '%1$s and %2$s more', 'wpcredits-program-manager' ), implode( ', ', array_slice( $names, 0, self::NAMED ) ), number_format_i18n( $more ) );
	}

	/**
	 * The link to the changes made, for the line over the list; '' while there is none.
	 *
	 * @return string Escaped markup.
	 */
	public static function changes_link(): string {
		if ( WPCPM_Institution_Talks_Bulk::count() < 1 ) {
			return '';
		}

		return WPCPM_UI::button(
			array(
				'label' => __( 'Undo an earlier change', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
				'href'  => '#' . self::CHANGES_ID,
			)
		);
	}

	/**
	 * A GET argument of this view, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string Letters, digits and hyphens.
	 */
	private static function asked( $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A view to read, which changes nothing; every other character is dropped here.
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? (string) preg_replace( '/[^A-Za-z0-9-]/', '', wp_unslash( (string) $_GET[ $name ] ) ) : '';
	}
}
