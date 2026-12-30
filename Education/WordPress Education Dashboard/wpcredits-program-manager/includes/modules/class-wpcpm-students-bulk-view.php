<?php
/**
 * The bar over the Students list, the page to check before several students are changed, and what came of it.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens of `WPCPM_Students_Bulk` (1.123.140), drawn by `WPCPM_Students_View`: a box on every row, the bar with each
 * action as a button from the start, and the page a press opens in the list's place.
 *
 * Every form carries the list's own choices, so each answer comes back to the list as it stood. The bar works without the
 * script: Select all is a link that opens the list with its students selected, and a press with nobody selected says so.
 * With it, a button works once a selected student can take its action.
 *
 * A list of several pages can be selected whole. Its other pages have no boxes here, so the bar posts what stands for them
 * (`BASE`) and which rows its own page drew (`DRAWN`): a box cleared on the page takes that student out, and nobody else.
 */
final class WPCPM_Students_Bulk_View {

	/** The admin-post actions, and the actions of their nonces (the second with the draft's id). */
	const ACTION_CHECK = 'wpcpm_students_bulk_check';
	const ACTION_DO    = 'wpcpm_students_bulk_do';

	/** The page of a draft, the list with a draft's students selected again, and the list with all selected: of its page, or
	 * with `EVERY` of every page. */
	const ARG_CHECK = 'wpcpm_students_check';
	const ARG_BACK  = 'wpcpm_students_back';
	const ARG_ALL   = 'wpcpm_students_select';

	/** All the filters leave, on every page: a value of `ARG_ALL` and of `BASE`. */
	const EVERY = 'every';

	/** What the bar posts of the students selected on other pages: `EVERY` or a draft's id; and the rows its page drew. */
	const BASE  = 'wpcpm_students_base';
	const DRAWN = 'wpcpm_students_drawn';

	/** The students the page to check listed, as its form posts them. */
	const LISTED = 'wpcpm_students_listed';

	/** The bar's form, its id, which each row's box names. */
	const FORM = 'wpcpm-students-bulk';

	/** The boxes' field, a list of keys, and the name of the bar's buttons, whose value is the action. */
	const FIELD = 'wpcpm_students_selected';
	const ACT   = 'wpcpm_students_do';

	/** The flash of an outcome. */
	const FLASH = 'students_bulk';

	/** The most students whose page has its two buttons under the list alone. */
	const LONG = 10;

	/** How many students a sentence names before it says how many more: of those done, and of those left out. */
	const NAMED = 5;
	const OUT   = 20;

	/** What an enrollment's key can hold; whose it is, the record says. */
	private const KEY = '/^[A-Za-z0-9]{1,40}\z/';

	/**
	 * Hook the two presses.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CHECK, array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_post_' . self::ACTION_DO, array( __CLASS__, 'handle_do' ) );
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * Which students of the whole list are selected as it is drawn: none, a page's, everybody's, or a draft's gone back from.
	 *
	 * @param string[] $page The keys of the page's rows.
	 * @param string[] $all  Those of every page, in the list's order.
	 * @return string[] Keys.
	 */
	public static function chosen( array $page, array $all ): array {
		$asked = self::asked( self::ARG_ALL );

		if ( '' !== $asked ) {
			return self::EVERY === $asked ? $all : $page;
		}

		$draft = WPCPM_Students_Bulk::drafted( self::asked( self::ARG_BACK ) );

		return null === $draft ? array() : array_values( array_intersect( $all, array_map( 'strval', array_keys( $draft['rows'] ) ) ) );
	}

	/**
	 * A row's box.
	 *
	 * @param string   $key  The enrollment's key.
	 * @param string   $name The student's name.
	 * @param string[] $can  The actions the row can be selected for (`WPCPM_Students_Bulk::can()`).
	 * @param bool     $on   Whether it is drawn selected.
	 * @return string Escaped markup.
	 */
	public static function box( string $key, string $name, array $can, bool $on ): string {
		return WPCPM_UI::pick(
			array(
				'form'  => self::FORM,
				'name'  => self::FIELD,
				'value' => $key,
				/* translators: %s: a school's or a person's name. What a screen reader says for the box that selects it. */
				'label' => sprintf( __( 'Select %s', 'wpcredits-program-manager' ), $name ),
				'on'    => $on,
				'off'   => array() === $can,
				'can'   => $can,
			)
		);
	}

	/**
	 * The bar over the list, with every action a student of this page can take, and one selected on another page.
	 *
	 * @param array[] $cans  For each row of the page, by its key, the actions it can be selected for.
	 * @param int     $on    How many of them are drawn selected.
	 * @param array[] $rest  The same for each student selected on another page.
	 * @param string  $here  The list's address.
	 * @param int     $whole How many students of the whole list can be selected.
	 * @param int     $pages How many pages the list has.
	 * @param string  $also  What else to say while nobody is selected.
	 * @return string Escaped markup; '' when no row can be selected.
	 */
	public static function bar( array $cans, int $on, array $rest, string $here, int $whole, int $pages, string $also = '' ): string {
		$total = count( array_filter( $cans ) );
		$more  = array_keys( array_fill_keys( array_merge( array(), ...array_values( $rest ) ), true ) );
		$can   = array_fill_keys( array_merge( $more, ...array_values( $cans ) ), true );
		$other = array() === $rest ? array() : array(
			self::BASE  => '' !== self::asked( self::ARG_ALL ) ? self::EVERY : self::asked( self::ARG_BACK ),
			self::DRAWN => implode( ' ', array_keys( $cans ) ),
		);
		$names = array(
			WPCPM_Students_Bulk::ENROLLMENT => __( 'Enrollment', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::EMAIL      => __( 'Email', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::LEAVING    => __( 'Leaving', 'wpcredits-program-manager' ),
		);
		$acts  = array();

		if ( $total < 1 ) {
			return '';
		}

		foreach ( WPCPM_Students_Bulk::actions() as $action => $one ) {
			if ( isset( $can[ $action ] ) ) {
				$acts[ $one['group'] ]['label']     = $names[ $one['group'] ];
				$acts[ $one['group'] ]['buttons'][] = array(
					'value' => $action,
					'label' => $one['label'],
					'kind'  => $one['kind'],
				);
			}
		}

		$hint = __( 'Select them in the list below, then press a button. You check everything on the next page before it is done.', 'wpcredits-program-manager' );

		$links = WPCPM_List_State::pick_links(
			$here,
			self::ARG_ALL,
			self::FORM,
			array(
				'page'  => $total,
				'on'    => $on,
				'rest'  => count( $rest ),
				'whole' => $whole,
				'pages' => $pages,
			)
		);

		if ( $whole > WPCPM_Students_Bulk::MAX ) {
			$links['every'] = '';
		}

		return WPCPM_UI::pick_bar(
			array(
				'id'        => self::FORM,
				'action'    => admin_url( 'admin-post.php' ),
				'label'     => __( 'What you can do with several students at once', 'wpcredits-program-manager' ),
				'hint'      => trim( $hint . ' ' . $also ),
				'next'      => __( 'Press a button. You check everything on the next page before it is done. A gray button fits none of the students you selected.', 'wpcredits-program-manager' ),
				'hidden'    => self::carried( self::ACTION_CHECK, self::ACTION_CHECK, $here, $other ),
				'most'      => $total,
				'rest_can'  => $more,
				'acts_name' => self::ACT,
				'acts'      => array_values( $acts ),
			) + $links
		);
	}

	/**
	 * After the list, the way back to the bar on a phone.
	 *
	 * @return string Escaped markup.
	 */
	public static function jump(): string {
		return WPCPM_UI::pick_jump(
			array(
				'id'    => self::FORM,
				'label' => __( 'Choose what to do', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * What a form of this view posts besides its fields: the action, its nonce and the list's own choices, by which it
	 * comes back.
	 *
	 * @param string $action The admin-post action.
	 * @param string $nonce  The nonce's action.
	 * @param string $here   The list's address.
	 * @param array  $fields What it posts besides.
	 * @return string Escaped markup.
	 */
	private static function carried( string $action, string $nonce, string $here, array $fields = array() ): string {
		return sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) ) . WPCPM_UI::nonce( $nonce, '_wpnonce', false ) . WPCPM_UI::hidden_fields( $here, $fields );
	}

	/*
	 * The page to check first
	 * --------------------------------------------------------------------
	 */

	/**
	 * Draw the page of the draft the address names, in the list's place.
	 *
	 * @param string   $here      The list's address.
	 * @param string   $page_name The page's H1, escaped, or ''.
	 * @param callable $shape     Takes an enrollment and answers its row as the list words it: name, track, institution.
	 * @return bool False when the address names none, or one that is gone: the list is drawn, and says so.
	 */
	public static function render_check( string $here, string $page_name, callable $shape ): bool {
		$draft = WPCPM_Students_Bulk::drafted( self::asked( self::ARG_CHECK ) );

		if ( null === $draft ) {
			return false;
		}

		$action = $draft['action'];
		$sorted = WPCPM_Students_Bulk::sorted( $draft );
		$rows   = $sorted['fits'];
		$n      = count( $rows );
		$emails = array();

		foreach ( $rows as $key => $record ) {
			$emails[ $key ] = self::email_of( $action, $record );
		}

		// One sentence for everybody is said over the list, and a column says it only where it differs.
		$differs = count( array_unique( $emails ) ) > 1;

		$one   = $differs ? '' : (string) reset( $emails );
		$ledes = array_filter( array( $n > 0 ? self::what( $action ) : '', $n > 0 ? $one : '' ) );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . $page_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The dashboard's own H1, escaped.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html( $n > 0 ? self::act( $action, $n ) : __( 'Nothing to do for the students you selected', 'wpcredits-program-manager' ) ) );

		if ( array() !== $ledes ) {
			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( implode( ' ', $ledes ) ) );
			/* translators: %s: the words on the button, as "Graduate 2 students". */
			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( sprintf( __( 'Nothing is done until you press %s.', 'wpcredits-program-manager' ), self::act( $action, $n ) ) ) );
		}

		echo '</div></header>';

		self::render_outcome();

		$back = WPCPM_UI::button(
			array(
				'label' => __( 'Go back', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => WPCPM_List_State::address( $here, array( self::ARG_BACK => $draft['id'] ) ) . '#' . self::FORM,
				'side'  => 'front',
			)
		);

		$left   = '';
		$spared = array_column( WPCPM_People::enrollments( $draft['spared'] ), 'name' );

		if ( array() !== $sorted['changed'] ) {
			$sorted['out'][] = array(
				'why'   => WPCPM_Students_Bulk::changed(),
				'names' => $sorted['changed'],
			);
		}

		foreach ( $sorted['out'] as $out ) {
			$long  = count( $out['names'] ) > self::OUT;
			$left .= WPCPM_UI::note( str_replace( WPCPM_Students_Bulk::NAMES, self::some( $out['names'], $long ? self::NAMED : self::OUT ), $out['why'] ) );

			if ( $long ) {
				/* translators: %s: how many names the line above cuts short, more than 20. */
				$left .= '<details class="wpcpm-students-check__all"><summary>' . esc_html( sprintf( __( 'Show all %s names', 'wpcredits-program-manager' ), number_format_i18n( count( $out['names'] ) ) ) ) . '</summary>' . WPCPM_UI::note( implode( ', ', $out['names'] ) ) . '</details>';
			}
		}

		if ( '' !== $left ) {
			$many = array_sum( array_map( 'count', array_column( $sorted['out'], 'names' ) ) );
			$head = $n > 0
				/* translators: 1: how many of the selected students are left out, 2: how many were selected. */
				? sprintf( _n( '%1$s of the %2$s you selected is left out', '%1$s of the %2$s you selected are left out', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ), number_format_i18n( $many + $n ) )
				: __( 'Why', 'wpcredits-program-manager' );

			$left = '<p class="wpcpm-students-check__heading">' . esc_html( $head ) . '</p>' . $left;
		}

		if ( array() !== $spared ) {
			/* translators: %s: students' names, with commas. */
			$left .= WPCPM_UI::note( sprintf( __( 'Not selected, because you cleared their box: %s.', 'wpcredits-program-manager' ), self::some( $spared, self::OUT ) ) );
		}

		if ( '' !== $left ) {
			echo '<div class="wpcpm-students-check__out">' . $left . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		if ( 0 === $n ) {
			echo WPCPM_UI::actions( array( $back ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return true;
		}

		$press = WPCPM_UI::button(
			array(
				'label' => self::act( $action, $n ),
				'kind'  => 'danger' === WPCPM_Students_Bulk::actions()[ $action ]['kind'] ? 'danger' : 'primary',
				'type'  => 'submit',
				'side'  => 'front',
			)
		);
		$press = WPCPM_UI::actions( array( $press, $back ) );

		$posts = self::carried(
			self::ACTION_DO,
			self::ACTION_DO . '_' . $draft['id'],
			$here,
			array(
				'draft'      => $draft['id'],
				self::LISTED => implode( ' ', array_keys( $rows ) ),
			)
		);

		// A long list has the two buttons over it as well: nobody scrolls past a hundred students to press one.
		printf(
			'<form method="post" action="%1$s" class="wpcpm-students-check" data-wpcpm-once data-wpcpm-busy="%2$s">%3$s%4$s%5$s%6$s%7$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' ),
			$posts, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in carried().
			self::fields( $action, $draft['typed'], $draft['problems'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			$n > self::LONG ? $press : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			self::table( $action, $rows, $differs ? $emails : array(), $shape ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			$press // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		);

		return true;
	}

	/**
	 * The students an action is for: who, and their state now and after it, or when they were invited.
	 *
	 * @param string   $action The action.
	 * @param array[]  $rows   The enrollments, by key.
	 * @param string[] $emails Who gets an email, by key, where it differs from one to another; empty for one sentence.
	 * @param callable $shape  Answers a row as the list words it.
	 * @return string Escaped markup.
	 */
	private static function table( string $action, array $rows, array $emails, callable $shape ): string {
		$invites = in_array( $action, array( WPCPM_Students_Bulk::INVITE, WPCPM_Students_Bulk::RESEND ), true );
		$facts   = $invites ? WPCPM_Invites::facts( array_column( $rows, 'user_id' ) ) : array();
		$none    = esc_html__( 'Not recorded', 'wpcredits-program-manager' );
		$student = array(
			'key'    => 'student',
			'label'  => __( 'Student', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$track   = array(
			'key'   => 'track',
			'label' => __( 'Track', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$invited = array(
			'key'   => 'invited',
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$now     = array(
			'key'   => 'now',
			'label' => __( 'Now', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$after   = array(
			'key'   => 'after',
			'label' => __( 'After', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$email   = array(
			'key'   => 'email',
			'label' => __( 'Email', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$columns = array( $student, $track );

		if ( $invites ) {
			$columns[] = $invited;
		} elseif ( 'welcome' !== $action ) {
			array_push( $columns, $now, $after );
		}

		if ( array() !== $emails ) {
			$columns[] = $email;
		}

		$out = WPCPM_UI::table_open( $columns, array( 'label' => __( 'The students this is for', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $key => $record ) {
			$row  = $shape( $record );
			$name = WPCPM_UI::breakable( '' !== $row['name'] ? $row['name'] : (string) $key ) . ( '' !== $row['institution'] ? WPCPM_UI::cell_sub( $row['institution'] ) : '' );
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $student, $name );
			$out .= '' === $row['track'] ? WPCPM_UI::cell( $track, $none, 'empty' ) : WPCPM_UI::cell( $track, esc_html( $row['track'] ) );

			if ( $invites ) {
				$out .= WPCPM_UI::cell( $invited, WPCPM_Invites::words( $facts[ (int) $record['user_id'] ] ) );
			} elseif ( 'welcome' !== $action ) {
				$out .= WPCPM_UI::cell( $now, self::state( (string) $record['state'] ) ) . WPCPM_UI::cell( $after, self::state( WPCPM_Enrollment_Card::after( $action, $record ) ) );
			}

			if ( array() !== $emails ) {
				$out .= WPCPM_UI::cell( $email, esc_html( $emails[ $key ] ) );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * A state as the list shows it.
	 *
	 * @param string $state A key of `WPCPM_Enrollment_States::states()`.
	 * @return string Escaped markup.
	 */
	private static function state( string $state ): string {
		return WPCPM_UI::tag( WPCPM_Enrollment_States::words( $state ), WPCPM_Enrollment_States::tone( $state ) );
	}

	/**
	 * What an action asks, once for everybody.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string Escaped markup; '' for an action that asks nothing.
	 */
	private static function fields( string $action, array $typed, array $problems ): string {
		$field = static function ( string $name, string $label, string $type, string $value, array $more ) use ( $typed, $problems ): string {
			return WPCPM_UI::field(
				array(
					'id'      => 'wpcpm-students-check-' . $name,
					'name'    => $name,
					'label'   => $label,
					'type'    => $type,
					'value'   => $typed[ $name ] ?? $value,
					'problem' => $problems[ $name ] ?? '',
					'side'    => 'front',
				) + $more
			);
		};
		$note  = $field(
			'note',
			__( 'Note', 'wpcredits-program-manager' ),
			'textarea',
			'',
			array(
				'need' => 'optional',
				'hint' => __( 'Kept in the history of each student. It is sent to nobody.', 'wpcredits-program-manager' ),
			)
		);
		$out   = '';

		switch ( $action ) {
			case 'enroll':
				$out = $field(
					'mentor',
					__( 'Mentor', 'wpcredits-program-manager' ),
					'combo',
					'',
					array(
						'need'    => 'optional',
						'options' => array( '' => __( 'Each student\'s own, if they have one', 'wpcredits-program-manager' ) ) + array_diff_key( WPCPM_Enrollment_Card::mentors(), array( '' => true ) ),
						'hint'    => __( 'A new mentor is emailed about their students.', 'wpcredits-program-manager' ),
					)
				) . $field(
					'start',
					__( 'Start date', 'wpcredits-program-manager' ),
					'date',
					'',
					array(
						'need' => 'optional',
						'hint' => __( 'Empty keeps each student\'s own start date. A student who has none starts today.', 'wpcredits-program-manager' ),
					)
				) . WPCPM_UI::choices(
					array(
						'id'      => 'wpcpm-students-check-welcome',
						'name'    => 'welcome',
						'options' => array(
							'1' => array(
								'label' => __( 'Send the welcome email now, also to those with no mentor', 'wpcredits-program-manager' ),
								'hint'  => __( 'A student with a mentor gets their track\'s welcome email now. One with none gets it when a mentor is set, unless you tick the box.', 'wpcredits-program-manager' ),
							),
						),
						'checked' => '1' === ( $typed['welcome'] ?? '' ) ? '1' : '',
					)
				);
				break;

			case 'graduate':
				$out = $field(
					'graduates_on',
					__( 'Graduation date', 'wpcredits-program-manager' ),
					'date',
					gmdate( 'Y-m-d' ),
					array(
						'need' => 'required',
						'hint' => __( 'Today or a later day.', 'wpcredits-program-manager' ),
					)
				) . $note;
				break;

			case 'drop_out':
				$reasons = WPCPM_Enrollment_Card::reasons();
				$out     = $field(
					'reason',
					__( 'Reason', 'wpcredits-program-manager' ),
					'select',
					'',
					array(
						'need'    => 'required',
						'options' => array( '' => __( 'Choose a reason', 'wpcredits-program-manager' ) ) + array_combine( $reasons, $reasons ),
						'hint'    => WPCPM_Enrollment_Card::reason_words(),
					)
				) . $note;
				break;

			case 'not_continuing':
				$out = $note;
				break;

			case 'reopen':
				$out = $field(
					'why',
					__( 'Why', 'wpcredits-program-manager' ),
					'textarea',
					'',
					array(
						'need' => 'required',
						'hint' => __( 'Kept in the history of each student. It is sent to nobody.', 'wpcredits-program-manager' ),
					)
				);
		}

		return '' === $out ? '' : '<div class="wpcpm-students-check__fields">' . $out . '</div>';
	}

	/**
	 * What an action does to each student, in a sentence.
	 *
	 * @param string $action The action.
	 * @return string
	 */
	private static function what( string $action ): string {
		$words = array(
			'enroll'                    => __( 'Each student is enrolled in their own track.', 'wpcredits-program-manager' ),
			'graduate'                  => __( 'They graduate on the day you choose.', 'wpcredits-program-manager' ),
			'resume'                    => __( 'Each enrollment goes on.', 'wpcredits-program-manager' ),
			'pending'                   => __( 'They wait for you to graduate them.', 'wpcredits-program-manager' ),
			'pause'                     => __( 'Each enrollment stands still until you press Resume.', 'wpcredits-program-manager' ),
			'back'                      => __( 'They go on with their track and do not wait to graduate any more.', 'wpcredits-program-manager' ),
			'reopen'                    => __( 'Each enrollment goes back to the state it had before it was closed, and the student can use the site as before.', 'wpcredits-program-manager' ),
			'welcome'                   => '',
			WPCPM_Students_Bulk::INVITE => __( 'Each student gets an email with a link to set a password. An email cannot be recalled.', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::RESEND => __( 'Each student gets an email with a new link to set a password. The link in their earlier email stops working.', 'wpcredits-program-manager' ),
			'drop_out'                  => __( 'For students who left or stopped taking part. They are recorded as dropped out.', 'wpcredits-program-manager' ),
			'not_continuing'            => __( 'For students who will not go on for another reason. They are recorded as not continuing.', 'wpcredits-program-manager' ),
			'failed'                    => __( 'For students whose time ended with the work not finished. They are recorded as not having completed the program.', 'wpcredits-program-manager' ),
			'spam'                      => __( 'Their registrations are marked as spam.', 'wpcredits-program-manager' ),
		);

		return $words[ $action ] ?? '';
	}

	/**
	 * The act in full: the page's title and the words on its button.
	 *
	 * @param string $action The action.
	 * @param int    $n      For how many students.
	 * @return string
	 */
	private static function act( string $action, int $n ): string {
		switch ( $action ) {
			case 'enroll':
				/* translators: %s: how many students. */
				$words = _n( 'Enroll %s student', 'Enroll %s students', $n, 'wpcredits-program-manager' );
				break;

			case 'graduate':
				/* translators: %s: how many students. */
				$words = _n( 'Graduate %s student', 'Graduate %s students', $n, 'wpcredits-program-manager' );
				break;

			case 'resume':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Resume %s enrollment', 'Resume %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'pending':
				/* translators: %s: how many students. */
				$words = _n( 'Mark %s student as pending graduation', 'Mark %s students as pending graduation', $n, 'wpcredits-program-manager' );
				break;

			case 'pause':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Pause %s enrollment', 'Pause %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'back':
				/* translators: %s: how many students. */
				$words = _n( 'Send %s student back to the track', 'Send %s students back to their tracks', $n, 'wpcredits-program-manager' );
				break;

			case 'reopen':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Reopen %s enrollment', 'Reopen %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'welcome':
				/* translators: %s: how many emails. */
				$words = _n( 'Send %s welcome email', 'Send %s welcome emails', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Students_Bulk::INVITE:
				/* translators: %s: how many invitations. */
				$words = _n( 'Send %s invitation', 'Send %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Students_Bulk::RESEND:
				/* translators: %s: how many invitations. */
				$words = _n( 'Resend %s invitation', 'Resend %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case 'drop_out':
				/* translators: %s: how many students. */
				$words = _n( 'Record %s student as dropped out', 'Record %s students as dropped out', $n, 'wpcredits-program-manager' );
				break;

			case 'not_continuing':
				/* translators: %s: how many students. */
				$words = _n( 'Record %s student as not continuing', 'Record %s students as not continuing', $n, 'wpcredits-program-manager' );
				break;

			case 'failed':
				/* translators: %s: how many students. */
				$words = _n( 'Record that %s student did not complete', 'Record that %s students did not complete', $n, 'wpcredits-program-manager' );
				break;

			default:
				/* translators: %s: how many registrations. */
				$words = _n( 'Mark %s registration as spam', 'Mark %s registrations as spam', $n, 'wpcredits-program-manager' );
		}

		return sprintf( $words, number_format_i18n( $n ) );
	}

	/**
	 * Who gets an email for one student; '' where the page says it elsewhere.
	 *
	 * @param string $action The action.
	 * @param array  $record The enrollment.
	 * @return string
	 */
	private static function email_of( string $action, array $record ): string {
		return in_array( $action, array( 'enroll', WPCPM_Students_Bulk::INVITE, WPCPM_Students_Bulk::RESEND ), true ) ? '' : WPCPM_Enrollment_Card::email_words( $action, $record );
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * A button of the bar: keep the draft and open its page, or say at the bar what is missing.
	 */
	public static function handle_check(): void {
		check_admin_referer( self::ACTION_CHECK );
		self::refuse_unless_allowed();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$here = WPCPM_Students_View::address_from( (array) $_POST );
		self::refuse_while_frozen( $here );

		$back = $here;
		$base = WPCPM_Request::posted_text( self::BASE );
		$keys = WPCPM_Request::posted_list( self::FIELD, self::KEY );
		$not  = array();

		if ( '' !== $base ) {
			$with = self::with_other_pages( $keys, $base );
			$keys = $with['keys'] ?? null;
			$not  = $with['spared'] ?? array();
			// A refusal below goes back to the list with the other pages selected still.
			$back = null === $keys ? $here : WPCPM_List_State::address( $here, array( self::EVERY === $base ? self::ARG_ALL : self::ARG_BACK => $base ) );
		}

		$id = null === $keys ? new WP_Error( 'wpcpm_bulk_gone', self::gone() ) : WPCPM_Students_Bulk::draft( WPCPM_Request::posted_text( self::ACT ), $keys, $not );

		if ( is_wp_error( $id ) ) {
			self::say( array( array( 'error', $id->get_error_message() ) ) );
			self::leave( $back . '#' . self::FORM );
		}

		self::leave( WPCPM_List_State::address( $here, array( self::ARG_CHECK => $id ) ) );
	}

	/**
	 * The students of a press of the bar whose selection goes over more pages than the one it was made on: those of the
	 * other pages, and of its own the ones still ticked.
	 *
	 * @param string[] $ticked The boxes ticked on the page.
	 * @param string   $base   `EVERY`, or the id of the draft gone back from.
	 * @return array{keys: string[], spared: string[]}|null `keys` in the list's order; `spared`: those whose box was
	 *                                                      cleared, then or now. Null when that draft is gone.
	 */
	private static function with_other_pages( array $ticked, string $base ): ?array {
		$spared = array();

		if ( self::EVERY === $base ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by the handler; each choice is cleaned where it is read.
			$all = WPCPM_Students_View::keys( (array) $_POST );
		} else {
			$draft = WPCPM_Students_Bulk::drafted( $base );

			if ( null === $draft ) {
				return null;
			}

			$all    = array_map( 'strval', array_keys( $draft['rows'] ) );
			$spared = $draft['spared'];
		}

		$cleared = array_diff( explode( ' ', WPCPM_Request::posted_text( self::DRAWN ) ), $ticked );

		return array(
			'keys'   => array_values( array_unique( array_merge( array_diff( $all, $cleared ), $ticked ) ) ),
			'spared' => array_values( array_unique( array_diff( array_merge( $spared, array_intersect( $all, $cleared ) ), $ticked ) ) ),
		);
	}

	/**
	 * The page's own button: carry the draft out and say, on the list, what came of it; or on the page again, what a
	 * field needs or how many are still to do.
	 */
	public static function handle_do(): void {
		$id = WPCPM_Request::posted_text( 'draft' );

		check_admin_referer( self::ACTION_DO . '_' . $id );
		self::refuse_unless_allowed();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$here  = WPCPM_Students_View::address_from( (array) $_POST );
		$page  = WPCPM_List_State::address( $here, array( self::ARG_CHECK => $id ) );
		$typed = array();

		foreach ( array( 'mentor', 'start', 'welcome', 'graduates_on', 'reason', 'note', 'why' ) as $field ) {
			$value = WPCPM_Request::posted_raw( $field, null );

			if ( null !== $value ) {
				$typed[ $field ] = $value;
			}
		}

		$draft = WPCPM_Students_Bulk::drafted( $id );

		// What was typed waits with the draft while the record takes no change.
		if ( null !== $draft && class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			WPCPM_Students_Bulk::hold( $draft, $typed );
		}

		self::refuse_while_frozen( $page );

		$done = WPCPM_Students_Bulk::press( $id, explode( ' ', WPCPM_Request::posted_text( self::LISTED ) ), $typed, get_current_user_id() );

		if ( null === $done ) {
			self::say( array( array( 'error', self::gone() ) ) );
			self::leave( $here );
		}

		if ( array() !== $done['problems'] ) {
			self::say( array( array( 'error', (string) reset( $done['problems'] ) ) ) );
			self::leave( $page );
		}

		self::say( self::outcome( $done['action'], $done ) );
		self::leave( $done['left'] > 0 ? WPCPM_List_State::address( $here, array( self::ARG_CHECK => $done['id'] ) ) : $here );
	}

	/**
	 * What came of a press, as the messages the next page prints: what was done, then who was not reached and why, then
	 * whom the page had left out.
	 *
	 * @param string $action The action.
	 * @param array  $done   `WPCPM_Students_Bulk::press()`'s answer.
	 * @return array[] Each a tone and its words.
	 */
	private static function outcome( string $action, array $done ): array {
		$out = array();

		if ( array() !== $done['queued'] ) {
			$sent = WPCPM_Invites::sent_several( (string) $done['queued'][0], (array) $done['queued'][1] );

			if ( array() !== $done['asked'] ) {
				/* translators: %s: students' names, with commas. */
				$sent[1] .= ' ' . sprintf( __( 'They go to: %s.', 'wpcredits-program-manager' ), self::some( $done['asked'] ) );
			}

			$out[] = $sent;
		}

		if ( array() !== $done['done'] ) {
			$out[] = array( 'success', implode( ' ', self::done_words( $action, $done['done'] ) ) );
		}

		// A queue that took nobody has said to press again.
		if ( $done['left'] > 0 && ( array() === $done['queued'] || array() !== $done['asked'] ) ) {
			/* translators: 1: how many students, 2: the words on the button, as "Graduate 40 students". */
			$out[] = array( 'info', sprintf( _n( '%1$s student is still to do. Press %2$s to go on.', '%1$s students are still to do. Press %2$s to go on.', $done['left'], 'wpcredits-program-manager' ), number_format_i18n( $done['left'] ), self::act( $action, $done['left'] ) ) );
		}

		$not = array();

		foreach ( array( $done['warned'], $done['refused'] ) as $by ) {
			foreach ( $by as $why => $names ) {
				$names = self::some( $names, self::OUT );
				$not[] = false !== strpos( $why, WPCPM_Students_Bulk::NAMES )
					? str_replace( WPCPM_Students_Bulk::NAMES, $names, $why )
					/* translators: 1: students' names, with commas, 2: a sentence that says what to know about them. */
					: sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $names, $why );
			}
		}

		if ( array() !== $not ) {
			$out[] = array( 'warning', implode( ' ', $not ) );
		}

		if ( array() !== $done['left_out'] ) {
			$left = array();

			foreach ( $done['left_out'] as $one ) {
				$left[] = str_replace( WPCPM_Students_Bulk::NAMES, self::some( $one['names'] ), $one['why'] );
			}

			$many = array_sum( array_map( 'count', array_column( $done['left_out'], 'names' ) ) );
			/* translators: 1: how many of the selected students nothing was done for, 2: sentences that say why, with their names. */
			$out[] = array( 'info', sprintf( __( 'Left out: %1$s. %2$s', 'wpcredits-program-manager' ), number_format_i18n( $many ), implode( ' ', $left ) ) );
		}

		return array() !== $out ? $out : array( array( 'error', self::gone() ) );
	}

	/**
	 * What was done, with the students named, and how many of them were emailed.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   `WPCPM_Students_Bulk::press()`'s `done`.
	 * @return string[] Sentences.
	 */
	private static function done_words( string $action, array $done ): array {
		$by    = array();
		$said  = array();
		$mails = count( array_filter( array_column( $done, 'mailed' ) ) );

		foreach ( $done as $one ) {
			$by[ $one['state'] . ' ' . $one['on'] ][] = $one;
		}

		foreach ( $by as $some ) {
			$n     = count( $some );
			$names = self::some( array_column( $some, 'name' ) );

			if ( 'welcome' === $action ) {
				/* translators: 1: how many students, 2: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student got the welcome email: %2$s.', '%1$s students got the welcome email: %2$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), $names );
			} elseif ( '' !== $some[0]['on'] ) {
				/* translators: 1: how many students, 2: a day, 3: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student graduates on %2$s: %3$s.', '%1$s students graduate on %2$s: %3$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), WPCPM_Dates::day( $some[0]['on'] ), $names ) . ' ' . __( 'The certificate email goes on that day.', 'wpcredits-program-manager' );
			} else {
				/* translators: 1: how many students, 2: the state they are in now, as "Graduated", 3: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student is now %2$s: %3$s.', '%1$s students are now %2$s: %3$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), WPCPM_Enrollment_States::words( $some[0]['state'] ), $names );
			}
		}

		if ( 'welcome' !== $action && array() === array_filter( array_column( $done, 'on' ) ) ) {
			$said[] = count( $done ) === $mails ? self::all_mailed( $action, $mails ) : (
				$mails > 0
					/* translators: %s: for how many students emails went, to them or to their institution. */
					? sprintf( _n( 'Emails were sent for %s student.', 'Emails were sent for %s students.', $mails, 'wpcredits-program-manager' ), number_format_i18n( $mails ) )
					: __( 'Nobody was emailed.', 'wpcredits-program-manager' )
			);
		}

		return $said;
	}

	/**
	 * Which email went, when it went to every student something was done for.
	 *
	 * @param string $action The action.
	 * @param int    $n      How many students, 1 or more.
	 * @return string
	 */
	private static function all_mailed( string $action, int $n ): string {
		if ( 'graduate' === $action ) {
			return _n( 'The certificate email went to them.', 'The certificate email went to each of them.', $n, 'wpcredits-program-manager' );
		}

		return in_array( $action, array( 'drop_out', 'not_continuing' ), true )
			? _n( 'An email went to them.', 'An email went to each of them.', $n, 'wpcredits-program-manager' )
			: _n( 'The welcome email went to them.', 'The welcome email went to each of them.', $n, 'wpcredits-program-manager' );
	}

	/**
	 * Some students by name: all of them up to a number, else the first ones and how many more.
	 *
	 * @param string[] $names The names.
	 * @param int      $most  The number.
	 * @return string
	 */
	private static function some( array $names, int $most = self::NAMED ): string {
		$more = count( $names ) - $most;

		if ( $more < 1 ) {
			return implode( ', ', $names );
		}

		/* translators: 1: some names, with commas, 2: how many more there are, 1 or more. */
		return sprintf( __( '%1$s and %2$s more', 'wpcredits-program-manager' ), implode( ', ', array_slice( $names, 0, $most ) ), number_format_i18n( $more ) );
	}

	/**
	 * What the reader's last press did, once; or that the page the address names is gone.
	 *
	 * @param bool $gone Whether the address names a draft that is no more.
	 */
	public static function render_outcome( bool $gone = false ): void {
		$said = WPCPM_Flash::take( self::FLASH );

		if ( ! is_array( $said ) ) {
			$said = $gone ? array( array( 'error', self::gone() ) ) : array();
		}

		foreach ( $said as $one ) {
			if ( is_array( $one ) && isset( $one[0], $one[1] ) && '' !== (string) $one[1] ) {
				echo WPCPM_Dashboard_Card::message( (string) $one[0], (string) $one[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
			}
		}
	}

	/**
	 * Whether the address names a draft's page.
	 *
	 * @return bool
	 */
	public static function is_asked(): bool {
		return '' !== self::asked( self::ARG_CHECK );
	}

	/**
	 * The sentence for a page whose draft was used, is another Administrator's or is over an hour old.
	 *
	 * @return string
	 */
	private static function gone(): string {
		return __( 'That page is out of date, so nothing was done. Select the students again.', 'wpcredits-program-manager' );
	}

	/**
	 * Only who manages the program, and only while the site keeps the record of students.
	 */
	private static function refuse_unless_allowed(): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html__( 'Students are changed here only once the site keeps the record of students.', 'wpcredits-program-manager' ), 403 );
		}
	}

	/**
	 * Go back, and say so, while the record takes no change.
	 *
	 * @param string $to Where to.
	 */
	private static function refuse_while_frozen( string $to ): void {
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::say( array( array( 'warning', WPCPM_People_Freeze::card_line() ) ) );
			self::leave( $to );
		}
	}

	/**
	 * Keep an outcome for the page the press comes back to.
	 *
	 * @param array[] $said Each a tone and its words.
	 */
	private static function say( array $said ): void {
		WPCPM_Flash::set( self::FLASH, $said );
	}

	/**
	 * Go to a page of the view. **This does not return.**
	 *
	 * @param string $to Its address, made by the view.
	 */
	private static function leave( string $to ): void {
		wp_safe_redirect( $to );
		exit;
	}

	/**
	 * An argument of the page's address, as text.
	 *
	 * @param string $name Its name.
	 * @return string
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) ) : '';
	}
}
