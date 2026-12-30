<?php
/**
 * The boxes, the bar and the page to check first, for a list that takes one action for several people.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens of a `WPCPM_Bulk` (1.123.141): a box on every row, the bar with each action as a button from the start, and
 * the page a press opens in the list's place.
 *
 * Every form carries the list's own choices, so each answer comes back to the list as it stood. The bar works without the
 * script: Select all is a link that opens the list with its rows selected, and a press with nobody selected says so. With
 * it, a button works once a selected row can take its action.
 *
 * A list of several pages can be selected whole. Its other pages have no boxes here, so the bar posts what stands for them
 * (`base`) and which rows its own page drew (`drawn`): a box cleared on the page takes that row out, and no other.
 *
 * A list extends this class with its names, its words and its table. The names of its arguments and fields are made from
 * `PREFIX`, so that two lists never read each other's.
 */
abstract class WPCPM_Bulk_Screen {

	/** The list's prefix: of its admin-post actions, its arguments, its fields and its flash. */
	const PREFIX = '';

	/** The bar's form, its id, which each row's box names. */
	const FORM = '';

	/** The list's engine, a class that extends `WPCPM_Bulk`. */
	const ENGINE = '';

	/** The fields the page to check may post. */
	const TYPED = array();

	/**
	 * Whether the bar draws every action of the list, on every page of it, so that what can be done is in sight from the
	 * start; one that fits nobody selected is gray. A list with many actions draws those a row of the page can take, and
	 * one selected on another page.
	 */
	const WHOLE_BAR = true;

	/** What a row's key can hold; whose it is, the record says. */
	const KEY = '/^[A-Za-z0-9_-]{1,64}\z/';

	/** All the filters leave, on every page: a value of the arguments `select` and `base`. */
	const EVERY = 'every';

	/** The most rows whose page to check has its two buttons under the table alone. */
	const LONG = 10;

	/** How many people a sentence names before it says how many more: of those done, and of those left out. */
	const NAMED = 5;
	const OUT   = 20;

	/*
	 * What a list says of itself
	 * --------------------------------------------------------------------
	 */

	/**
	 * The words of the list, by their use: `bar` (what the bar is, for a screen reader), `hint` (before anybody is
	 * selected), `next` (once somebody is), `nothing` (the title of a page whose action fits none), `table` (the page's
	 * table), `gone` (a page whose draft was used, is another Administrator's or is over an hour old), `off` (a press while
	 * the site does not keep the record).
	 *
	 * @return array<string, string>
	 */
	abstract protected static function words(): array;

	/**
	 * The bar's groups, in order, with their names.
	 *
	 * @return array<string, string>
	 */
	abstract protected static function groups(): array;

	/**
	 * The list's address from the choices a form carried.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	abstract protected static function address_from( array $from ): string;

	/**
	 * The keys of every row the choices a form carried leave, on every page, that can be selected.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[]
	 */
	abstract protected static function keys_from( array $from ): array;

	/**
	 * The act in full: the title of the page to check and the words on its button.
	 *
	 * @param string $action The action.
	 * @param int    $n      For how many.
	 * @return string
	 */
	abstract protected static function act( string $action, int $n ): string;

	/**
	 * What the action does, and who is emailed, said over the table.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records it is for, by key.
	 * @return string '' when the table alone says it.
	 */
	abstract protected static function what( string $action, array $rows ): string;

	/**
	 * Who the action is for, in a table.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records, by key.
	 * @return string Escaped markup.
	 */
	abstract protected static function table( string $action, array $rows ): string;

	/**
	 * What was done, with the people named.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   What `WPCPM_Bulk::one()` answered of each.
	 * @return string[] Sentences.
	 */
	abstract protected static function done_words( string $action, array $done ): array;

	/**
	 * That some are still to do, and what to press.
	 *
	 * @param string $action The action.
	 * @param int    $left   How many.
	 * @return string
	 */
	abstract protected static function left_words( string $action, int $left ): string;

	/**
	 * What the action asks, once for everybody.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string Escaped markup; '' for an action that asks nothing.
	 */
	abstract protected static function fields( string $action, array $typed, array $problems ): string;

	/**
	 * Whether the site keeps the record this list changes: here, that of the students and the mentors.
	 *
	 * @return bool
	 */
	protected static function keeps_record(): bool {
		return WPCPM_People::on_site();
	}

	/**
	 * Whether that record takes no change at this moment.
	 *
	 * @return bool
	 */
	protected static function frozen(): bool {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/*
	 * The names
	 * --------------------------------------------------------------------
	 */

	/**
	 * Hook the two presses.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . static::name( 'bulk_check' ), array( static::class, 'handle_check' ) );
		add_action( 'admin_post_' . static::name( 'bulk_do' ), array( static::class, 'handle_do' ) );
	}

	/**
	 * One of the list's names: the two admin-post actions, which are also the actions of their nonces, `bulk_check` and
	 * `bulk_do`; the arguments of its address, `check` (the page of a draft), `back` (the list with a draft's rows
	 * selected again) and `select` (the list with all selected: of its page, or with `EVERY` of every page); and the
	 * fields `selected` (a row's box), `do` (the button pressed), `base`, `drawn` and `listed` (the rows the page to check
	 * listed).
	 *
	 * @param string $what Which.
	 * @return string
	 */
	public static function name( string $what ): string {
		return static::PREFIX . '_' . $what;
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * Which rows of the whole list are selected as it is drawn: none, a page's, everybody's, or a draft's gone back from.
	 *
	 * @param string[] $page The keys of the page's rows.
	 * @param string[] $all  Those of every page, in the list's order.
	 * @return string[] Keys.
	 */
	public static function chosen( array $page, array $all ): array {
		$asked = self::asked( static::name( 'select' ) );

		if ( '' !== $asked ) {
			return self::EVERY === $asked ? $all : $page;
		}

		$draft = call_user_func( array( static::ENGINE, 'drafted' ), self::asked( static::name( 'back' ) ) );

		return null === $draft ? array() : array_values( array_intersect( $all, call_user_func( array( static::ENGINE, 'selected' ), $draft ) ) );
	}

	/**
	 * A row's box.
	 *
	 * @param string   $key  The row's key.
	 * @param string   $name The person's name.
	 * @param string[] $can  The actions the row can be selected for.
	 * @param bool     $on   Whether it is drawn selected.
	 * @return string Escaped markup.
	 */
	public static function box( string $key, string $name, array $can, bool $on ): string {
		return WPCPM_UI::pick(
			array(
				'form'  => static::FORM,
				'name'  => static::name( 'selected' ),
				'value' => $key,
				/* translators: %s: a school's or a person's name. What a screen reader says for the box that selects it. */
				'label' => sprintf( __( 'Select %s', 'wpcredits-program-manager' ), $name ),
				'on'    => $on && array() !== $can,
				'off'   => array() === $can,
				'can'   => $can,
			)
		);
	}

	/**
	 * The bar over the list, with its actions as buttons (`WHOLE_BAR` says which).
	 *
	 * @param array[] $cans  For each row of the page, by its key, the actions it can be selected for.
	 * @param int     $on    How many of them are drawn selected.
	 * @param array[] $rest  The same for each row selected on another page.
	 * @param string  $here  The list's address.
	 * @param int     $whole How many rows of the whole list can be selected.
	 * @param int     $pages How many pages the list has.
	 * @param string  $also  What else to say while nobody is selected.
	 * @param array[] $away  The same as `$cans` for the rows of the other pages, so a bar that shows only what the list
	 *                       can take shows the same on every page; none for a bar that shows every action.
	 * @return string Escaped markup; '' when no row can be selected.
	 */
	public static function bar( array $cans, int $on, array $rest, string $here, int $whole, int $pages, string $also = '', array $away = array() ): string {
		$total  = count( array_filter( $cans ) );
		$more   = array_keys( array_fill_keys( array_merge( array(), ...array_values( $rest ) ), true ) );
		$can    = array_fill_keys( array_merge( $more, ...array_values( $cans ), ...array_values( $away ) ), true );
		$words  = static::words();
		$engine = static::ENGINE;
		$acts   = array();
		$other  = array() === $rest ? array() : array(
			static::name( 'base' )  => '' !== self::asked( static::name( 'select' ) ) ? self::EVERY : self::asked( static::name( 'back' ) ),
			static::name( 'drawn' ) => implode( ' ', array_keys( $cans ) ),
		);

		if ( $total < 1 ) {
			return '';
		}

		$drawn = static::WHOLE_BAR ? $engine::actions() : array_intersect_key( $engine::actions(), $can );

		foreach ( static::groups() as $group => $label ) {
			$buttons = array();

			foreach ( $drawn as $action => $one ) {
				if ( $group === $one['group'] ) {
					$buttons[] = array(
						'value' => $action,
						'label' => $one['label'],
						'kind'  => $one['kind'],
					);
				}
			}

			if ( array() !== $buttons ) {
				$acts[] = array(
					'label'   => $label,
					'buttons' => $buttons,
				);
			}
		}

		$links = WPCPM_List_State::pick_links(
			$here,
			static::name( 'select' ),
			static::FORM,
			array(
				'page'  => $total,
				'on'    => $on,
				'rest'  => count( $rest ),
				'whole' => $whole,
				'pages' => $pages,
			)
		);

		// A press would refuse so many.
		if ( $whole > $engine::MAX ) {
			$links['every'] = '';
		}

		return WPCPM_UI::pick_bar(
			array(
				'id'        => static::FORM,
				'action'    => admin_url( 'admin-post.php' ),
				'label'     => $words['bar'],
				'hint'      => trim( $words['hint'] . ' ' . $also ),
				'next'      => $words['next'],
				'hidden'    => self::carried( static::name( 'bulk_check' ), static::name( 'bulk_check' ), $here, $other ),
				'most'      => $total,
				'rest_can'  => $more,
				'acts_name' => static::name( 'do' ),
				'acts'      => $acts,
			) + $links
		);
	}

	/**
	 * A list with its bar over it and, after it, the way back to the bar on a phone.
	 *
	 * @param string $bar  `bar()`; '' for a list with no row to select.
	 * @param string $rows The table and its pages, escaped.
	 * @return string Escaped markup.
	 */
	public static function around( string $bar, string $rows ): string {
		if ( '' === $bar ) {
			return $rows;
		}

		return WPCPM_UI::picks_open() . $bar . $rows . WPCPM_UI::pick_jump(
			array(
				'id'    => static::FORM,
				'label' => __( 'Choose what to do', 'wpcredits-program-manager' ),
			)
		) . WPCPM_UI::picks_close();
	}

	/**
	 * What a form of the list posts besides its fields: the action, its nonce and the list's own choices, by which it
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
	 * @param string $here      The list's address.
	 * @param string $page_name The page's H1, escaped, or ''.
	 * @return bool False when the address names none, or one that is gone: the list is drawn, and says so.
	 */
	public static function render_check( string $here, string $page_name ): bool {
		$engine = static::ENGINE;
		$draft  = $engine::drafted( self::asked( static::name( 'check' ) ) );

		if ( null === $draft ) {
			return false;
		}

		$action = $draft['action'];
		$sorted = $engine::sorted( $draft );
		$rows   = $sorted['fits'];
		$n      = count( $rows );
		$what   = $n > 0 ? static::what( $action, $rows ) : '';

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . $page_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The dashboard's own H1, escaped.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html( $n > 0 ? static::act( $action, $n ) : static::words()['nothing'] ) );

		if ( '' !== $what ) {
			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( $what ) );
			/* translators: %s: the words on the button, as "Graduate 2 students". */
			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( sprintf( __( 'Nothing is done until you press %s.', 'wpcredits-program-manager' ), static::act( $action, $n ) ) ) );
		}

		echo '</div></header>';

		static::render_outcome();

		$back = WPCPM_UI::button(
			array(
				'label' => __( 'Go back', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => WPCPM_List_State::address( $here, array( static::name( 'back' ) => $draft['id'] ) ) . '#' . static::FORM,
				'side'  => 'front',
			)
		);

		if ( array() !== $sorted['changed'] ) {
			$sorted['out'][] = array(
				'why'   => $engine::changed(),
				'names' => $sorted['changed'],
			);
		}

		echo self::left_out( $sorted['out'], $n, $engine::names( $draft['spared'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in left_out().

		if ( 0 === $n ) {
			echo WPCPM_UI::actions( array( $back ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return true;
		}

		$press = WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => static::act( $action, $n ),
						'kind'  => 'danger' === $engine::actions()[ $action ]['kind'] ? 'danger' : 'primary',
						'type'  => 'submit',
						'side'  => 'front',
					)
				),
				$back,
			)
		);
		$posts = self::carried(
			static::name( 'bulk_do' ),
			static::name( 'bulk_do' ) . '_' . $draft['id'],
			$here,
			array(
				'draft'                  => $draft['id'],
				static::name( 'listed' ) => implode( ' ', array_keys( $rows ) ),
			)
		);
		$asks  = static::fields( $action, $draft['typed'], $draft['problems'] );

		// The sheet names these parts for the Students list, which had them first. A long one has the two buttons over it as
		// well: nobody scrolls past a hundred people to press one.
		printf(
			'<form method="post" action="%1$s" class="wpcpm-students-check" data-wpcpm-once data-wpcpm-busy="%2$s">%3$s%4$s%5$s%6$s%7$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' ),
			$posts, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in carried().
			'' === $asks ? '' : '<div class="wpcpm-students-check__fields">' . $asks . '</div>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			$n > self::LONG ? $press : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			static::table( $action, $rows ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			$press // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		);

		return true;
	}

	/**
	 * Who is left out, and why; and whose box was cleared after everybody was selected, so that a slip is seen here.
	 *
	 * @param array[]  $out    `WPCPM_Bulk::sorted()`'s.
	 * @param int      $fits   How many the action does fit.
	 * @param string[] $spared The names of those whose box was cleared.
	 * @return string Escaped markup; '' for nobody.
	 */
	private static function left_out( array $out, int $fits, array $spared ): string {
		$lines = '';
		$many  = array_sum( array_map( 'count', array_column( $out, 'names' ) ) );

		foreach ( $out as $one ) {
			$long   = count( $one['names'] ) > self::OUT;
			$lines .= WPCPM_UI::note( str_replace( WPCPM_Bulk::NAMES, self::some( $one['names'], $long ? self::NAMED : self::OUT ), $one['why'] ) );

			if ( $long ) {
				/* translators: %s: how many names the line above cuts short, more than 20. */
				$lines .= '<details class="wpcpm-students-check__all"><summary>' . esc_html( sprintf( __( 'Show all %s names', 'wpcredits-program-manager' ), number_format_i18n( count( $one['names'] ) ) ) ) . '</summary>' . WPCPM_UI::note( implode( ', ', $one['names'] ) ) . '</details>';
			}
		}

		if ( '' !== $lines ) {
			$head = $fits > 0
				/* translators: 1: how many of the selected people are left out, 2: how many were selected. */
				? sprintf( _n( '%1$s of the %2$s you selected is left out', '%1$s of the %2$s you selected are left out', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ), number_format_i18n( $many + $fits ) )
				: __( 'Why', 'wpcredits-program-manager' );
			$lines = '<p class="wpcpm-students-check__heading">' . esc_html( $head ) . '</p>' . $lines;
		}

		if ( array() !== $spared ) {
			/* translators: %s: people's names, with commas. */
			$lines .= WPCPM_UI::note( sprintf( __( 'Not selected, because you cleared their box: %s.', 'wpcredits-program-manager' ), self::some( $spared, self::OUT ) ) );
		}

		return '' === $lines ? '' : '<div class="wpcpm-students-check__out">' . $lines . '</div>';
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * A button of the bar: keep the draft and open its page, or say at the bar what is missing.
	 */
	public static function handle_check(): void {
		check_admin_referer( static::name( 'bulk_check' ) );
		self::refuse_unless_allowed();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$here = static::address_from( (array) $_POST );
		self::refuse_while_frozen( $here );

		$back = $here;
		$base = WPCPM_Request::posted_text( static::name( 'base' ) );
		$keys = WPCPM_Request::posted_list( static::name( 'selected' ), static::KEY );
		$not  = array();

		if ( '' !== $base ) {
			$with = self::with_other_pages( $keys, $base );
			$keys = $with['keys'] ?? null;
			$not  = $with['spared'] ?? array();
			// A refusal below goes back to the list with the other pages selected still.
			$back = null === $keys ? $here : WPCPM_List_State::address( $here, array( static::name( self::EVERY === $base ? 'select' : 'back' ) => $base ) );
		}

		$id = null === $keys ? new WP_Error( 'wpcpm_bulk_gone', static::words()['gone'] ) : call_user_func( array( static::ENGINE, 'draft' ), WPCPM_Request::posted_text( static::name( 'do' ) ), $keys, $not );

		if ( is_wp_error( $id ) ) {
			self::say( array( array( 'error', $id->get_error_message() ) ) );
			self::leave( $back . '#' . static::FORM );
		}

		self::leave( WPCPM_List_State::address( $here, array( static::name( 'check' ) => $id ) ) );
	}

	/**
	 * The rows of a press of the bar whose selection goes over more pages than the one it was made on: those of the other
	 * pages, and of its own the ones still ticked.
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
			$all = static::keys_from( (array) $_POST );
		} else {
			$draft = call_user_func( array( static::ENGINE, 'drafted' ), $base );

			if ( null === $draft ) {
				return null;
			}

			$all    = call_user_func( array( static::ENGINE, 'selected' ), $draft );
			$spared = $draft['spared'];
		}

		$cleared = array_diff( explode( ' ', WPCPM_Request::posted_text( static::name( 'drawn' ) ) ), $ticked );

		return array(
			'keys'   => array_values( array_unique( array_merge( array_diff( $all, $cleared ), $ticked ) ) ),
			'spared' => array_values( array_unique( array_diff( array_merge( $spared, array_intersect( $all, $cleared ) ), $ticked ) ) ),
		);
	}

	/**
	 * The page's own button: carry the draft out and say, on the list, what came of it; or on the page again, what a field
	 * needs or how many are still to do.
	 */
	public static function handle_do(): void {
		$id = WPCPM_Request::posted_text( 'draft' );

		check_admin_referer( static::name( 'bulk_do' ) . '_' . $id );
		self::refuse_unless_allowed();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$here   = static::address_from( (array) $_POST );
		$check  = static::name( 'check' );
		$page   = WPCPM_List_State::address( $here, array( $check => $id ) );
		$engine = static::ENGINE;
		$typed  = array();

		foreach ( static::TYPED as $field ) {
			$value = WPCPM_Request::posted_raw( $field, null );

			if ( null !== $value ) {
				$typed[ $field ] = $value;
			}
		}

		$draft = $engine::drafted( $id );

		// What was typed waits with the draft while the record takes no change.
		if ( null !== $draft && static::frozen() ) {
			$engine::hold( $draft, $typed );
		}

		self::refuse_while_frozen( $page );

		$done = $engine::press( $id, explode( ' ', WPCPM_Request::posted_text( static::name( 'listed' ) ) ), $typed, get_current_user_id() );

		if ( null === $done ) {
			self::say( array( array( 'error', static::words()['gone'] ) ) );
			self::leave( $here );
		}

		if ( array() !== $done['problems'] ) {
			self::say( array( array( 'error', (string) reset( $done['problems'] ) ) ) );
			self::leave( $page );
		}

		self::say( self::outcome( $done['action'], $done ) );
		self::leave( $done['left'] > 0 ? WPCPM_List_State::address( $here, array( $check => $done['id'] ) ) : $here );
	}

	/**
	 * What came of a press, as the messages the next page prints: what was done, then who was not reached and why, then
	 * whom the page had left out.
	 *
	 * @param string $action The action.
	 * @param array  $done   `WPCPM_Bulk::press()`'s answer.
	 * @return array[] Each a tone and its words.
	 */
	private static function outcome( string $action, array $done ): array {
		$out = array();

		if ( array() !== $done['queued'] ) {
			$sent = WPCPM_Invites::sent_several( (string) $done['queued'][0], (array) $done['queued'][1] );

			if ( array() !== $done['asked'] ) {
				/* translators: %s: people's names, with commas. */
				$sent[1] .= ' ' . sprintf( __( 'They go to: %s.', 'wpcredits-program-manager' ), self::some( $done['asked'] ) );
			}

			$out[] = $sent;
		}

		if ( array() !== $done['done'] ) {
			$out[] = array( 'success', implode( ' ', static::done_words( $action, $done['done'] ) ) );
		}

		// A queue that took nobody has said to press again.
		if ( $done['left'] > 0 && ( array() === $done['queued'] || array() !== $done['asked'] ) ) {
			$out[] = array( 'info', static::left_words( $action, $done['left'] ) );
		}

		$not = array();

		foreach ( array( $done['warned'], $done['refused'] ) as $by ) {
			foreach ( $by as $why => $names ) {
				$names = self::some( $names, self::OUT );
				$not[] = false !== strpos( $why, WPCPM_Bulk::NAMES )
					? str_replace( WPCPM_Bulk::NAMES, $names, $why )
					/* translators: 1: people's names, with commas, 2: a sentence that says what to know about them. */
					: sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $names, $why );
			}
		}

		if ( array() !== $not ) {
			$out[] = array( 'warning', implode( ' ', $not ) );
		}

		if ( array() !== $done['left_out'] ) {
			$left = array();

			foreach ( $done['left_out'] as $one ) {
				$left[] = str_replace( WPCPM_Bulk::NAMES, self::some( $one['names'] ), $one['why'] );
			}

			$many = array_sum( array_map( 'count', array_column( $done['left_out'], 'names' ) ) );
			/* translators: 1: how many of the selected people nothing was done for, 2: sentences that say why, with their names. */
			$out[] = array( 'info', sprintf( __( 'Left out: %1$s. %2$s', 'wpcredits-program-manager' ), number_format_i18n( $many ), implode( ' ', $left ) ) );
		}

		return array() !== $out ? $out : array( array( 'error', static::words()['gone'] ) );
	}

	/**
	 * Some people by name: all of them up to a number, else the first ones and how many more.
	 *
	 * @param string[] $names The names.
	 * @param int      $most  The number.
	 * @return string
	 */
	protected static function some( array $names, int $most = self::NAMED ): string {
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
		$said = WPCPM_Flash::take( static::name( 'bulk' ) );

		if ( ! is_array( $said ) ) {
			$said = $gone ? array( array( 'error', static::words()['gone'] ) ) : array();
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
		return '' !== self::asked( static::name( 'check' ) );
	}

	/**
	 * Only who manages the program, and only while the site keeps the record.
	 */
	private static function refuse_unless_allowed(): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! static::keeps_record() ) {
			wp_die( esc_html( static::words()['off'] ), 403 );
		}
	}

	/**
	 * Go back, and say so, while the record takes no change.
	 *
	 * @param string $to Where to.
	 */
	private static function refuse_while_frozen( string $to ): void {
		if ( static::frozen() ) {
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
		WPCPM_Flash::set( static::name( 'bulk' ), $said );
	}

	/**
	 * Go to a page of the list. **This does not return.**
	 *
	 * @param string $to Its address, made by the list.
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
