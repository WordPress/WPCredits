<?php
/**
 * The surface switch for the shared interface parts, and the parts' sheet and script.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says which screens draw the shared parts (assets/css/parts.css) and which still draw their own markup.
 *
 * A screen names itself when its render begins, `enter()`, and leaves at the end, `leave()`; the parts'
 * branch of a renderer asks `on()`. `LIVE` lists the surfaces and the wp-admin tabs (`<page slug>/<tab>`)
 * that are on: the Administrator Dashboard since release 1, the Institution Dashboard since its frame's release, the
 * Mentor Report Card and the Student Report Card (`report-cards`) since theirs; every other one is off until a release
 * adds its own,
 * so every other page renders as before.
 */
final class WPCPM_UI {

	/** The surfaces and wp-admin tabs that are on: the Administrator Dashboard (release 1), the Institution Dashboard, the Report Cards. */
	const LIVE = array( 'administrator', 'institution', 'report-cards' );

	/** The surfaces outside wp-admin; a wp-admin tab is named `<page slug>/<tab>`. */
	const SURFACES = array( 'administrator', 'sponsor', 'institution', 'report-cards' );

	/** The sheet's handle. */
	const STYLE = 'wpcpm-parts';

	/** The script's handle. */
	const SCRIPT = 'wpcpm-parts';

	/**
	 * The plugin's sheets of the front end, by handle, in the one order a page prints them.
	 *
	 * Where two rules weigh the same, the one read later wins, so the order is part of how a page looks. A page has
	 * some of these, always in this order, whichever part of it asked first (`order_styles()`): what every page has,
	 * the parts, the dashboards' shared sheet, a dashboard's own, the frame, the sheets of single views, the public
	 * forms, and last what stands over any page. The Help button's is the last of all: it is asked for after the
	 * page's content, and two of its rules win over WordPress's own styles by being read after them, so nothing may
	 * stand on it.
	 *
	 * A new sheet gets its place here; bin/test-sheet-order.php fails until it has one.
	 */
	const SHEETS = array(
		'wpcpm-language',
		'wpcpm-parts',
		'wpcpm-mentor-dashboard',
		'wpcpm-administrator-dashboard',
		'wpcpm-institution-dashboard',
		'wpcpm-student-dashboard',
		'wpcpm-sponsor-dashboard',
		'wpcpm-dashboard-frame',
		'wpcpm-administrator-guide',
		'wpcpm-report-print',
		'wpcpm-tutor-transcripts',
		'wpcpm-mentor-checker',
		'wpcpm-cohort-timeline',
		'wpcpm-tracks',
		'wpcpm-emails-view',
		'wpcpm-settings',
		'wpcpm-triage',
		'wpcpm-call-calendar',
		'wpcpm-report-form',
		'wpcpm-community-events',
		'wpcpm-mentor-application',
		'wpcpm-institution-application',
		'wpcpm-sponsor-application',
		'wpcpm-waiting',
		'wpcpm-tutor',
		'wpcpm-handbook',
		'wpcpm-notices',
		'wpcpm-help-center',
	);

	/** The compact Viewing as control's label beside its box, and its box (Task 14): `WPCPM_Dashboards::render_combo()` prints them. */
	const VIEWING_LABEL = 'wpcpm-ui-viewing__label';
	const VIEWING_BOX   = 'wpcpm-ui-viewing__box';

	/**
	 * The surfaces named so far, the innermost last.
	 *
	 * @var string[]
	 */
	private static $stack = array();

	/**
	 * A list the suites put in place of LIVE, or null.
	 *
	 * @var string[]|null
	 */
	private static $live = null;

	/**
	 * Name the surface that is drawing.
	 *
	 * @param string $surface A surface, or a wp-admin tab as `<page slug>/<tab>`.
	 */
	public static function enter( string $surface ): void {
		self::$stack[] = $surface;
	}

	/**
	 * Return to the surface named before the last enter().
	 */
	public static function leave(): void {
		array_pop( self::$stack );
	}

	/**
	 * The surface that is drawing, '' when none was named.
	 *
	 * @return string
	 */
	public static function surface(): string {
		return empty( self::$stack ) ? '' : (string) end( self::$stack );
	}

	/**
	 * Whether the surface that is drawing is on.
	 *
	 * @return bool
	 */
	public static function on(): bool {
		$surface = self::surface();
		return '' !== $surface && in_array( $surface, self::live(), true );
	}

	/**
	 * The surfaces and tabs that are on.
	 *
	 * @return string[]
	 */
	public static function live(): array {
		return null === self::$live ? self::LIVE : self::$live;
	}

	/**
	 * Replace LIVE; for the suites only. Null puts the constant back.
	 *
	 * @param string[]|null $surfaces The surfaces to count as on.
	 */
	public static function set_live( ?array $surfaces ): void {
		self::$live = $surfaces;
	}

	/**
	 * The class a surface's root prints while its switch is on, with its leading space.
	 *
	 * @return string
	 */
	public static function root_class(): string {
		return self::on() ? ' wpcpm-ui-on' : '';
	}

	/**
	 * Register the parts' sheet and script, once each.
	 */
	public static function register_assets(): void {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/parts.css', array(), WPCPM_VERSION );
		}

		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script( self::SCRIPT, WPCPM_PLUGIN_URL . 'assets/js/parts.js', array(), WPCPM_VERSION, true );
		}
	}

	/**
	 * Print the page's sheets in the order of `SHEETS`: each of them that is on the page is made to depend on the one
	 * before it. Runs last on `wp_print_styles`, when every part of the page has asked for its own and every other plugin
	 * has taken away what it takes away.
	 */
	public static function order_styles(): void {
		$styles = wp_styles();
		$before = '';

		foreach ( self::SHEETS as $handle ) {
			if ( ! $styles->query( $handle, 'enqueued' ) || ! self::prints( $styles, $handle ) ) {
				continue;
			}

			if ( '' !== $before && ! in_array( $before, $styles->registered[ $handle ]->deps, true ) ) {
				$styles->registered[ $handle ]->deps[] = $before;
			}

			$before = $handle;
		}
	}

	/**
	 * Whether WordPress can print a sheet: it prints none whose dependency nobody registered, and nothing that stands
	 * on such a sheet, so none of them may be named as the one before.
	 *
	 * @param WP_Styles $styles The page's sheets.
	 * @param string    $handle The sheet's handle.
	 */
	private static function prints( $styles, string $handle ): bool {
		if ( ! isset( $styles->registered[ $handle ] ) ) {
			return false;
		}

		foreach ( $styles->registered[ $handle ]->deps as $needed ) {
			if ( ! self::prints( $styles, $needed ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Enqueue the parts' script, registering it first.
	 */
	public static function enqueue_script(): void {
		self::register_assets();
		wp_enqueue_script( self::SCRIPT );
	}

	/**
	 * Which side a part is drawn for: wp-admin or the front end.
	 *
	 * @param array $args The part's arguments; `side` is 'front' or 'admin'.
	 * @return string 'admin' or 'front'.
	 */
	private static function side( array $args ): string {
		if ( isset( $args['side'] ) && in_array( $args['side'], array( 'front', 'admin' ), true ) ) {
			return $args['side'];
		}
		return is_admin() ? 'admin' : 'front';
	}

	/**
	 * A button or a link drawn as one (design 2.1).
	 *
	 * The front end prints the frame's `wpcpm-btn` classes; wp-admin prints WordPress's own `button` and adds
	 * only the danger and quiet modifiers.
	 *
	 * @param array $args label, kind (primary, secondary, danger, quiet, quiet-danger), type (submit or button),
	 *                    href, name, value, form, formaction (the address a submit posts its form to, in place of the
	 *                    form's own; a link and a type="button" print none), confirm, controls, expanded, context,
	 *                    aria_label, describedby (the id of a line that says what it does, where that line does not stand
	 *                    just above it), hidden, id, side,
	 *                    data (the plugin's own hooks: `array( 'wpcpm-cancel' => true, 'wpcpm-for' => 'done' )`
	 *                    prints `data-wpcpm-cancel data-wpcpm-for="done"`; true prints the bare attribute).
	 *                    A link also takes rel (its words, as `nofollow` or `noopener noreferrer`) and target (`_blank`
	 *                    alone; anything else prints none), printed after its address: a file's download, a Drive folder
	 *                    opened in a tab of its own, as today's links open them (Institution Dashboard, Task 21). Without
	 *                    them, and on a button, the markup is as before.
	 * @return string Escaped markup.
	 */
	public static function button( array $args ): string {
		$kind  = isset( $args['kind'] ) ? (string) $args['kind'] : 'primary';
		$admin = 'admin' === self::side( $args );
		$all   = array(
			'secondary'    => array( 'wpcpm-btn wpcpm-btn--secondary', 'button' ),
			'danger'       => array( 'wpcpm-btn wpcpm-btn--danger', 'button wpcpm-btn--danger' ),
			'quiet'        => array( 'wpcpm-btn wpcpm-btn--quiet', 'button wpcpm-btn--quiet' ),
			'quiet-danger' => array( 'wpcpm-btn wpcpm-btn--quiet wpcpm-btn--danger', 'button wpcpm-btn--quiet wpcpm-btn--danger' ),
		);
		$pair  = $all[ $kind ] ?? array( 'wpcpm-btn', 'button button-primary' );
		$class = $admin ? $pair[1] : $pair[0];

		$href = isset( $args['href'] ) ? (string) $args['href'] : '';
		$type = '';
		$out  = '';
		if ( '' !== $href ) {
			$out .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '"';
			// How the link opens, as the link it replaces opened (Task 21).
			if ( isset( $args['rel'] ) && 1 === preg_match( '/^[a-z]+( [a-z]+)*\z/', (string) $args['rel'] ) ) {
				$out .= ' rel="' . esc_attr( (string) $args['rel'] ) . '"';
			}
			if ( isset( $args['target'] ) && '_blank' === $args['target'] ) {
				$out .= ' target="_blank"';
			}
		} else {
			$type = isset( $args['type'] ) && 'button' === $args['type'] ? 'button' : 'submit';
			$out .= '<button type="' . $type . '" class="' . esc_attr( $class ) . '"';
		}
		// A name, a value and a form belong to a form control; a link prints its id only.
		foreach ( array(
			'id'    => 'id',
			'name'  => 'name',
			'value' => 'value',
			'form'  => 'form',
		) as $key => $attr ) {
			if ( '' !== $href && 'id' !== $key ) {
				continue;
			}
			if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] ) {
				$out .= ' ' . $attr . '="' . esc_attr( (string) $args[ $key ] ) . '"';
			}
		}
		// The address a submit posts its form to: a link and a button that submits nothing have none to change.
		if ( 'submit' === $type && isset( $args['formaction'] ) && '' !== (string) $args['formaction'] ) {
			$out .= ' formaction="' . esc_url( (string) $args['formaction'] ) . '"';
		}
		if ( isset( $args['confirm'] ) && '' !== (string) $args['confirm'] ) {
			$out .= ' data-wpcpm-confirm="' . esc_attr( (string) $args['confirm'] ) . '"';
		}
		if ( isset( $args['controls'] ) && '' !== (string) $args['controls'] ) {
			$out .= ' aria-controls="' . esc_attr( (string) $args['controls'] ) . '" aria-expanded="' . ( ! empty( $args['expanded'] ) ? 'true' : 'false' ) . '"';
		}
		if ( isset( $args['aria_label'] ) && '' !== (string) $args['aria_label'] ) {
			$out .= ' aria-label="' . esc_attr( (string) $args['aria_label'] ) . '"';
		}
		if ( isset( $args['describedby'] ) && '' !== (string) $args['describedby'] ) {
			$out .= ' aria-describedby="' . esc_attr( (string) $args['describedby'] ) . '"';
		}
		if ( ! empty( $args['hidden'] ) ) {
			$out .= ' hidden';
		}
		$out .= self::data_attrs( $args['data'] ?? array() );
		$out .= '>' . esc_html( (string) ( $args['label'] ?? '' ) );
		if ( isset( $args['context'] ) && '' !== (string) $args['context'] ) {
			$out .= '<span class="screen-reader-text"> ' . esc_html( (string) $args['context'] ) . '</span>';
		}
		return $out . ( '' !== $href ? '</a>' : '</button>' );
	}

	/**
	 * The icons a status tag can carry, each drawn in the tag's own color on a 14px square: a ticked box, an empty
	 * box and an arrow.
	 */
	const TAG_ICONS = array(
		'tick'  => '<rect x="1.75" y="1.75" width="10.5" height="10.5" rx="1.5"/><path d="M4.3 7.2l1.9 1.9 3.5-4"/>',
		'box'   => '<rect x="1.75" y="1.75" width="10.5" height="10.5" rx="1.5"/>',
		'arrow' => '<path d="M2.5 7h9M8 3.5 11.5 7 8 10.5"/>',
	);

	/**
	 * A status tag (design 2.2): red, amber, green or blue; any other tone is neutral.
	 *
	 * Blue is the brand's tint, for the one thing on a list that is the reader's to do next. An icon repeats what
	 * the words say for the eye, before them, and is hidden from a screen reader: the words stay the state.
	 *
	 * @param string $words The words.
	 * @param string $tone  red, amber, green, blue or ''.
	 * @param string $title The tag's tooltip, '' for none (the tag then prints as before): today's words a tag kept from the
	 *                      mark it replaces, such as the People card's "The program writes to this address about the
	 *                      institution." (Institution Dashboard, Task 20).
	 * @param string $icon  tick, box, arrow, or '' for none (any other value is none).
	 * @return string Escaped markup.
	 */
	public static function tag( string $words, string $tone = '', string $title = '', string $icon = '' ): string {
		$class = in_array( $tone, array( 'red', 'amber', 'green', 'blue' ), true ) ? 'wpcpm-status wpcpm-status--' . $tone : 'wpcpm-status';
		$mark  = '';

		if ( isset( self::TAG_ICONS[ $icon ] ) ) {
			$class .= ' wpcpm-status--icon';
			// The icon's own name is a fixed key of TAG_ICONS; the sheet turns the arrow over in a right-to-left language.
			$mark = '<svg class="wpcpm-status__icon wpcpm-status__icon--' . $icon . '" width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::TAG_ICONS[ $icon ] . '</svg>';
		}

		return '<span class="' . $class . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>' . $mark . esc_html( $words ) . '</span>';
	}

	/**
	 * The tag of a step on a list a person works through, the same wherever such a list is drawn: done is green with
	 * a ticked box, the step to take next is blue with an arrow, and a step still to do is amber with an empty box. A
	 * step the reader may leave out is neutral, with no icon.
	 *
	 * @param string $state done, next, optional, or anything else for a step still to do.
	 * @param string $words The state in the reader's words.
	 * @return string Escaped markup.
	 */
	public static function state_tag( string $state, string $words ): string {
		if ( 'done' === $state ) {
			return self::tag( $words, 'green', '', 'tick' );
		}

		if ( 'optional' === $state ) {
			return self::tag( $words );
		}

		return 'next' === $state ? self::tag( $words, 'blue', '', 'arrow' ) : self::tag( $words, 'amber', '', 'box' );
	}

	/**
	 * An in-card heading (design 2.11).
	 *
	 * @param string $text  The words.
	 * @param string $level h2 to h6; anything else is h4.
	 * @param string $id    An id, or ''.
	 * @return string Escaped markup.
	 */
	public static function heading( string $text, string $level = 'h4', string $id = '' ): string {
		$level = in_array( $level, array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $level : 'h4';
		$id    = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		return '<' . $level . ' class="wpcpm-ui-h"' . $id . '>' . esc_html( $text ) . '</' . $level . '>';
	}

	/**
	 * The line above a form that says what it does (design 2.5); muted, the note a card prints under a list it cut
	 * ("N more are waiting").
	 *
	 * @param string $text The words, escaped here.
	 * @param string $tone 'muted' or '' (any other value is '').
	 * @param string $id   An id, or '' (the line then prints as it did without one).
	 * @param string $html The line as markup the caller already escaped (a sentence with its link after its words),
	 *                     printed as given in place of the text; '' for none, and the text is printed as before.
	 * @param string $names A class of the caller's after the part's own (a line its module's print sheet hides; the
	 *                      Institution Dashboard, Task 18), '' for none, and the line is printed as before.
	 * @return string Escaped markup.
	 */
	public static function intro( string $text, string $tone = '', string $id = '', string $html = '', string $names = '' ): string {
		return '<p class="' . esc_attr( 'wpcpm-ui-intro' . ( 'muted' === $tone ? ' wpcpm-ui-intro--muted' : '' ) . ( '' !== trim( $names ) ? ' ' . trim( $names ) : '' ) ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . ( '' !== $html ? $html : esc_html( $text ) ) . '</p>';
	}

	/**
	 * A list of sentences to read, not to tick (an agreement's review checklist): a plain list, each sentence a line of
	 * its own class, so the sheet keys the room between two lines on the line and never on an element.
	 *
	 * @param array $lines   Plain sentences, escaped here; or a line as `array( 'text' => sentence, 'body' => markup )`,
	 *                       its body markup the caller built from the parts and escaped (as actions() takes buttons),
	 *                       printed after the sentence inside its item: a step and the form that carries it out (the
	 *                       Collaboration Agreement's steps; Institution Dashboard, Task 21, fix round 1). A line with no
	 *                       body, or an empty one, prints as a plain line does.
	 * @param bool  $ordered True: the sentences are steps taken in their order, an ordered list numbered by the
	 *                       browser (the Collaboration Agreement's three steps; Institution Dashboard, Task 21); false,
	 *                       or none, prints the list as before.
	 * @return string Escaped markup, or '' for no lines.
	 */
	public static function checklist( array $lines, bool $ordered = false ): string {
		$items = '';
		foreach ( $lines as $line ) {
			$body = '';
			if ( is_array( $line ) ) {
				$body = (string) ( $line['body'] ?? '' );
				$line = (string) ( $line['text'] ?? '' );
			}
			$items .= '<li class="wpcpm-ui-checklist__item">' . esc_html( (string) $line ) . $body . '</li>';
		}
		$list = $ordered ? 'ol' : 'ul';
		return '' === $items ? '' : '<' . $list . ' class="wpcpm-ui-checklist">' . $items . '</' . $list . '>';
	}

	/**
	 * Fields that belong together, side by side where there is room for them and one under another where there is not
	 * (1.123.145). Each keeps its own label, hint and error.
	 *
	 * @param string[] $fields Escaped markup, one each; an empty one is left out.
	 * @return string Escaped markup.
	 */
	public static function side_by_side( array $fields ): string {
		$out = '';
		foreach ( $fields as $field ) {
			$out .= '' !== (string) $field ? '<div class="wpcpm-ui-pair__item">' . $field . '</div>' : '';
		}
		return '' !== $out ? '<div class="wpcpm-ui-pair">' . $out . '</div>' : '';
	}

	/**
	 * The steps of a task a person works through in order, each with its number: a list of folds, so the page shows the one
	 * step to take now, and the others when somebody opens them (1.123.145: a Collaboration Agreement, a semester report).
	 *
	 * @param array[] $steps Each: title; body (escaped markup); state (`done`, `now` for the step to take now, or anything
	 *                       else for a later one); second (a plain phrase on a fold's closed line); fold (bool, true: false
	 *                       is a step that stands open under a heading); open (bool, a fold's); id.
	 * @return string Escaped markup; '' for no steps.
	 */
	public static function steps( array $steps ): string {
		$out    = '';
		$number = 0;
		foreach ( $steps as $step ) {
			++$number;
			$state = in_array( $step['state'] ?? '', array( 'done', 'now' ), true ) ? $step['state'] : '';
			$title = (string) ( $step['title'] ?? '' );
			$body  = (string) ( $step['body'] ?? '' );
			$id    = (string) ( $step['id'] ?? '' );
			$tag   = 'done' === $state ? self::state_tag( 'done', __( 'Done', 'wpcredits-program-manager' ) ) : '';
			$out  .= '<li class="wpcpm-ui-steps__item' . ( '' !== $state ? ' wpcpm-ui-steps__item--' . $state : '' ) . '"' . ( 'now' === $state ? ' aria-current="step"' : '' ) . '>'
				. '<span class="wpcpm-ui-steps__mark" aria-hidden="true">' . $number . '</span>';
			if ( false === ( $step['fold'] ?? true ) ) {
				$out .= '<div class="wpcpm-ui-steps__open"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . self::heading( $title, 'h3' ) . $tag . $body . '</div>';
			} else {
				$fold = array(
					'id'     => $id,
					'title'  => $title,
					'second' => (string) ( $step['second'] ?? '' ),
					'tag'    => $tag,
					'open'   => ! empty( $step['open'] ),
				);
				$out .= self::inner_open( $fold ) . $body . self::inner_close();
			}
			$out .= '</li>';
		}
		return '' === $out ? '' : '<ol class="wpcpm-ui-steps">' . $out . '</ol>';
	}

	/**
	 * The stages something goes through, side by side where there is room, with the one it is at marked: for a record whose
	 * next step is the reader's or somebody else's (1.123.174, a mentor application). `steps()` is for a task the reader
	 * works through alone, each step with its own fold.
	 *
	 * @param array[] $stages Each: title; says (plain text: what happens there, or the day it was done); state (`done`,
	 *                        `now`, or anything else for a later one).
	 * @return string Escaped markup; '' for no stages.
	 */
	public static function stages( array $stages ): string {
		$out    = '';
		$number = 0;
		foreach ( $stages as $stage ) {
			++$number;
			$state = in_array( $stage['state'] ?? '', array( 'done', 'now' ), true ) ? $stage['state'] : '';
			$says  = (string) ( $stage['says'] ?? '' );
			$out  .= '<li class="wpcpm-ui-stages__item' . ( '' !== $state ? ' wpcpm-ui-stages__item--' . $state : '' ) . '"' . ( 'now' === $state ? ' aria-current="step"' : '' ) . '>'
				. '<span class="wpcpm-ui-stages__mark" aria-hidden="true">' . $number . '</span>'
				. '<div class="wpcpm-ui-stages__text"><strong class="wpcpm-ui-stages__title">' . esc_html( (string) ( $stage['title'] ?? '' ) ) . '</strong>'
				. ( 'done' === $state ? ' ' . self::state_tag( 'done', __( 'Done', 'wpcredits-program-manager' ) ) : '' )
				. ( '' !== $says ? '<span class="wpcpm-ui-stages__says">' . esc_html( $says ) . '</span>' : '' ) . '</div></li>';
		}
		return '' === $out ? '' : '<ol class="wpcpm-ui-stages">' . $out . '</ol>';
	}

	/**
	 * `stages()` of something by how far it is: those before are done and say their day where it is known, the one it is at
	 * is marked, and the later ones say what will happen (1.123.175).
	 *
	 * @param int     $at     How many stages are done; below 0 for something that goes through them no more.
	 * @param array[] $stages Each: title; says (what happens there); done (when it was done, a timestamp, or 0).
	 * @return string Escaped markup.
	 */
	public static function stages_at( int $at, array $stages ): string {
		if ( $at < 0 ) {
			return '';
		}

		foreach ( $stages as $i => $stage ) {
			$done = (int) ( $stage['done'] ?? 0 );

			$stages[ $i ]['state'] = $i < $at ? 'done' : ( $i === $at ? 'now' : '' );
			$stages[ $i ]['says']  = $i < $at ? ( $done > 0 ? (string) WPCPM_Dates::day( $done ) : '' ) : (string) ( $stage['says'] ?? '' );
		}

		return self::stages( $stages );
	}

	/**
	 * An action row (design 2.5): the buttons in the order given, then the buttons' own consequence.
	 *
	 * @param string[] $buttons     Markup from button(), already escaped.
	 * @param string   $consequence What the button does to others, or ''.
	 * @return string Escaped markup.
	 */
	public static function actions( array $buttons, string $consequence = '' ): string {
		$out = '<div class="wpcpm-ui-actions">' . implode( '', $buttons );
		if ( '' !== $consequence ) {
			$out .= '<p class="wpcpm-ui-consequence">' . esc_html( $consequence ) . '</p>';
		}
		return $out . '</div>';
	}

	/**
	 * A form field (design 2.4): the label over the box, Required or Optional in words, the hint under the
	 * box and tied to it, and the plugin's own refusal markup when the field was refused.
	 *
	 * @param array $args id, name, label (required); type (text, email, url, search, date, time, number,
	 *                    textarea, select; anything else is text; a time is drawn as a date is, 200px), value,
	 *                    options (value to label, for a select), long (a select up to 640px), need (required,
	 *                    optional or ''), hint, rows (a textarea), attrs (minlength, maxlength, min, max, step,
	 *                    placeholder, autocomplete; pattern on a text, email, url or search box only), problem
	 *                    (the refusal sentence, '' for none), required_attr (false: `need` required prints the word
	 *                    alone and no `required` on the box, for a box the handler refuses empty although today's form
	 *                    leaves that to the server, so what the browser refuses stays as it is; the box then carries
	 *                    `aria-required="true"`, so a screen reader hears what the word says; true by default), disabled
	 *                    (true prints `disabled` on the box; false or none prints the box as before).
	 *                    `side` is accepted and not used: the field's markup is the same on both sides.
	 *                    `attrs` may also hold `inputmode` (text, url, email, numeric, decimal, tel, search or none; any
	 *                    other value prints none), printed after the others: a box of text that brings the address keyboard,
	 *                    as today's forms draw a website (Institution Dashboard, Task 19). Without it the box is as before.
	 *                    And `readonly`, for a box whose text is there to be copied (the Sponsors view's listing).
	 *                    type `combo`: the one combobox (`WPCPM_Dashboards::render_combo()`, the field the application form
	 *                    draws for a long list) in a field's wrapper, its label and its boxes in the field's classes, the need
	 *                    word after the label, the hint and the refusal under it and tied to both boxes; it also takes
	 *                    options (value to label, in the order to draw them), find, none and count (the field's words);
	 *                    `required_attr` false prints no `required` on its select, as for any box. Task 19.
	 *                    It also takes add, add_name and add_label, for a field that takes a name that is not on its list
	 *                    (`render_combo()` says what each prints).
	 *                    `data`: the box's data attributes, name (without `data-`) to value, by button()'s rule: a name of
	 *                    lowercase words joined by hyphens, true for the name alone, false or null for none, printed after
	 *                    the name, so a box keeps its script's hooks (Gate B, 18 Dec: the planner's repeat count, the time
	 *                    zone, the hours' copy selects). Without it the box is as before. A `combo` takes none: its
	 *                    select is the shared combobox's, which carries no hooks of the caller's.
	 *                    `after`: one link, `array( 'href' => ..., 'label' => ..., 'outside' => bool )`, drawn as the field's
	 *                    last line: a text link in the hint's paragraph, so its first letter is on the box's edge and it
	 *                    stands at a hint's distance (1.123.104: Open the help desk link). An outside link opens in a tab of
	 *                    its own, as the dashboards' other outside links. No address, no line; without it the field is as
	 *                    before.
	 * @return string Escaped markup.
	 */
	public static function field( array $args ): string {
		$id      = (string) ( $args['id'] ?? '' );
		$name    = (string) ( $args['name'] ?? '' );
		$type    = isset( $args['type'] ) ? (string) $args['type'] : 'text';
		$need    = (string) ( $args['need'] ?? '' );
		$hint    = (string) ( $args['hint'] ?? '' );
		$problem = (string) ( $args['problem'] ?? '' );
		$hint_id = '' !== $hint ? $id . '-hint' : '';

		if ( 'combo' === $type && class_exists( 'WPCPM_Dashboards' ) ) {
			return self::combo( $args, $id, $name, $need, $hint, $problem, $hint_id );
		}

		$type  = in_array( $type, array( 'text', 'email', 'url', 'search', 'date', 'time', 'number', 'textarea', 'select' ), true ) ? $type : 'text';
		$value = (string) ( $args['value'] ?? '' );

		$class = 'wpcpm-ui-field__control';
		if ( in_array( $type, array( 'date', 'number', 'textarea', 'select' ), true ) ) {
			$class .= ' wpcpm-ui-field__control--' . $type;
		} elseif ( 'time' === $type ) {
			// A time is as wide as a date (design 2.4), by the date's own class.
			$class .= ' wpcpm-ui-field__control--date';
		}
		if ( 'select' === $type && ! empty( $args['long'] ) ) {
			$class .= ' wpcpm-ui-field__control--long';
		}

		$common = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
		// The box's script hooks, by button()'s rule (Gate B, 18 Dec).
		$common .= self::data_attrs( $args['data'] ?? array() );
		if ( 'required' === $need && false !== ( $args['required_attr'] ?? true ) ) {
			$common .= ' required';
		} elseif ( 'required' === $need ) {
			// The word says Required where the browser is not asked to refuse the box empty; a screen reader is told
			// so too (Task 18c).
			$common .= ' aria-required="true"';
		}
		if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
			foreach ( array( 'minlength', 'maxlength', 'min', 'max', 'step', 'placeholder', 'autocomplete', 'readonly' ) as $attr ) {
				if ( isset( $args['attrs'][ $attr ] ) && '' !== (string) $args['attrs'][ $attr ] ) {
					$common .= ' ' . $attr . '="' . esc_attr( (string) $args['attrs'][ $attr ] ) . '"';
				}
			}
			// The browser reads a pattern on a box of one line of text alone.
			if ( in_array( $type, array( 'text', 'email', 'url', 'search' ), true ) && isset( $args['attrs']['pattern'] ) && '' !== (string) $args['attrs']['pattern'] ) {
				$common .= ' pattern="' . esc_attr( (string) $args['attrs']['pattern'] ) . '"';
			}
			// The keyboard a phone brings for the box (Task 19); only the browser's own words.
			if ( isset( $args['attrs']['inputmode'] ) && in_array( (string) $args['attrs']['inputmode'], array( 'text', 'url', 'email', 'numeric', 'decimal', 'tel', 'search', 'none' ), true ) ) {
				$common .= ' inputmode="' . (string) $args['attrs']['inputmode'] . '"';
			}
		}
		// A box the form may not use, as today's form draws it (the correction form's Students half while the site cannot tell
		// which entry a change belongs to; Institution Dashboard, Task 16).
		if ( ! empty( $args['disabled'] ) ) {
			$common .= ' disabled';
		}
		$common .= WPCPM_Form_Errors::attrs( $id, $problem, $hint_id );

		if ( 'textarea' === $type ) {
			$rows = isset( $args['rows'] ) ? (int) $args['rows'] : 0;
			// esc_textarea(), not esc_html(): esc_html() leaves an entity as it is, so typing kept with a typed-out
			// "&lt;" in it would come back as "<".
			$control = '<textarea class="' . $class . '"' . $common . ( $rows > 0 ? ' rows="' . $rows . '"' : '' ) . '>' . "\n" . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'select' === $type ) {
			$control = '<select class="' . $class . '"' . $common . '>';
			foreach ( ( isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array() ) as $option => $words ) {
				// Options under a heading of their own: the lessons of a course's module.
				$under = is_array( $words );
				$some  = $under ? (array) ( $words['options'] ?? array() ) : array( $option => $words );

				$control .= $under ? '<optgroup label="' . esc_attr( (string) ( $words['label'] ?? '' ) ) . '">' : '';
				foreach ( $some as $one => $said ) {
					$control .= '<option value="' . esc_attr( (string) $one ) . '"' . ( (string) $one === $value ? ' selected' : '' ) . '>' . esc_html( (string) $said ) . '</option>';
				}
				$control .= $under ? '</optgroup>' : '';
			}
			$control .= '</select>';
		} else {
			$control = '<input type="' . $type . '" class="' . $class . '"' . $common . ' value="' . esc_attr( $value ) . '">';
		}

		$word = self::need_word( $need );

		$out = '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="' . esc_attr( $id ) . '">' . esc_html( (string) ( $args['label'] ?? '' ) ) . self::need_gap( $word ) . '</label>' . $control;
		if ( '' !== $hint ) {
			$out .= '<p class="wpcpm-ui-field__hint" id="' . esc_attr( $hint_id ) . '">' . esc_html( $hint ) . '</p>';
		}
		$after = isset( $args['after'] ) && is_array( $args['after'] ) ? $args['after'] : array();
		if ( '' !== (string) ( $after['href'] ?? '' ) ) {
			$out .= '<p class="wpcpm-ui-field__hint"><a href="' . esc_url( (string) $after['href'] ) . '"'
				. ( ! empty( $after['outside'] ) ? ' rel="noopener noreferrer" target="_blank"' : '' )
				. '>' . esc_html( (string) ( $after['label'] ?? '' ) ) . '</a></p>';
		}
		return $out . WPCPM_Form_Errors::problem( $id, $problem ) . '</div>';
	}

	/**
	 * Fields side by side (short pages, 1.123.145): as many to a line as have room, up to the number given, and one under
	 * another where there is none. The fields of a line share their top edge and a hint stands under its own field.
	 *
	 * @param string[] $fields Markup from field(), file() or a wrapper around them, already escaped.
	 * @param int      $most   The most to a line, 2 or 3.
	 * @return string Escaped markup, or '' for no fields.
	 */
	public static function columns( array $fields, int $most = 2 ): string {
		return array() === $fields ? '' : '<div class="wpcpm-ui-cols' . ( 3 === $most ? ' wpcpm-ui-cols--3' : '' ) . '">' . implode( '', $fields ) . '</div>';
	}

	/**
	 * The need word of a field, a choice group or a file box (design 2.4): "Required" or "Optional" in words, in its
	 * span, or '' for any other need. need_gap() puts it after the label's text.
	 *
	 * @param string $need required, optional or ''.
	 * @return string Escaped markup, or ''.
	 */
	private static function need_word( string $need ): string {
		if ( 'required' === $need ) {
			return '<span class="wpcpm-ui-field__need">' . esc_html__( 'Required', 'wpcredits-program-manager' ) . '</span>';
		}
		if ( 'optional' === $need ) {
			return '<span class="wpcpm-ui-field__need">' . esc_html__( 'Optional', 'wpcredits-program-manager' ) . '</span>';
		}
		return '';
	}

	/**
	 * The need word as it follows a label's text: one ordinary space, then the word's span, so a screen reader reads
	 * "Reason Required" and never "ReasonRequired"; the span's margin is the design's 6px less that space (parts.css).
	 * Nothing when there is no word.
	 *
	 * @param string $word The need word's markup, or ''.
	 * @return string
	 */
	private static function need_gap( string $word ): string {
		return '' === $word ? '' : ' ' . $word;
	}

	/**
	 * The one combobox as a field (field()'s type `combo`, Task 19): `WPCPM_Dashboards::render_combo()`, called and not
	 * copied, so its select, its hidden field, its list and its script are the ones every other form draws; given the
	 * field's label class and the select's box classes, the need word after the label's words, and the problem's and the
	 * hint's ids for both boxes, as field() ties a box's. Without the script the select is the field and works alone.
	 *
	 * @param array  $args    field()'s arguments.
	 * @param string $id      The select's id.
	 * @param string $name    The name it posts.
	 * @param string $need    required, optional or ''.
	 * @param string $hint    The hint, or ''.
	 * @param string $problem The refusal sentence, or ''.
	 * @param string $hint_id The hint's id, or ''.
	 * @return string Escaped markup.
	 */
	private static function combo( array $args, string $id, string $name, string $need, string $hint, string $problem, string $hint_id ): string {
		$described = array();
		if ( '' !== trim( $problem ) ) {
			$described[] = WPCPM_Form_Errors::problem_id( $id );
		}
		if ( '' !== $hint_id ) {
			$described[] = $hint_id;
		}

		ob_start();
		WPCPM_Dashboards::render_combo(
			array(
				'id'            => $id,
				'name'          => $name,
				'options'       => isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array(),
				'current'       => $args['value'] ?? '',
				'label'         => (string) ( $args['label'] ?? '' ),
				'find'          => (string) ( $args['find'] ?? '' ),
				'none'          => (string) ( $args['none'] ?? '' ),
				'count'         => (string) ( $args['count'] ?? '' ),
				'need_html'     => self::need_gap( self::need_word( $need ) ),
				'describedby'   => implode( ' ', $described ),
				'invalid'       => '' !== trim( $problem ),
				'required'      => 'required' === $need && false !== ( $args['required_attr'] ?? true ),
				// Required in words with no `required` on the select: a screen reader is told so too, as field() tells it.
				'aria_required' => 'required' === $need && false === ( $args['required_attr'] ?? true ),
				'label_class'   => 'wpcpm-ui-field__label',
				'box_class'     => 'wpcpm-ui-field__control wpcpm-ui-field__control--select',
				// A field that takes a name that is not on its list: the extra row's words, and the box of a browser without the script.
				'add'           => (string) ( $args['add'] ?? '' ),
				'add_name'      => (string) ( $args['add_name'] ?? '' ),
				'add_label'     => (string) ( $args['add_label'] ?? '' ),
				'add_class'     => 'wpcpm-ui-field__control',
			)
		);
		$out = '<div class="wpcpm-ui-field wpcpm-ui-field--combo">' . (string) ob_get_clean();
		if ( '' !== $hint ) {
			$out .= '<p class="wpcpm-ui-field__hint" id="' . esc_attr( $hint_id ) . '">' . esc_html( $hint ) . '</p>';
		}
		return $out . WPCPM_Form_Errors::problem( $id, $problem ) . '</div>';
	}

	/**
	 * A choice group, or one checkbox that is its own question (design 2.4, "Choice group"; 3.3).
	 *
	 * A group with a legend is a `fieldset` with no border whose legend is the field's label, Required or Optional in
	 * words after it when `need` says so. One checkbox with no legend is its own field: no `fieldset`, its label the
	 * question. Each option is a `label` holding its input and then its words, the option's own hint under its words
	 * and tied to its input with `aria-describedby`; the input is named by its words alone (`aria-labelledby`) when a
	 * hint follows them, so the hint is said once, as a description.
	 *
	 * @param array $args id (the input's id for one checkbox alone; for a group, each input's id is it and the
	 *                    option's value, `{id}-{value}`), legend, name, type (radio or checkbox; anything else is
	 *                    checkbox), options (value to label, or value to `array( 'label' => ..., 'hint' => ... )`; with
	 *                    `'locked' => true` the option is drawn as it is and cannot be changed, and a ticked one still
	 *                    posts its value: the statuses of the Settings page; with `'address' => ...` in place of a hint an
	 *                    email address stands on a line of its own under the words, `address()`), checked (a value or a list of values), need (required, optional or ''). `required` is printed
	 *                    on a radio group's inputs and on a checkbox alone; a group of checkboxes says it in words only.
	 *                    problem (the refusal sentence of a checkbox alone, tied to it as field() ties a box's: `aria-invalid`,
	 *                    the sentence named before the option's hint, printed under the label, the wrapper then a field's
	 *                    too; '' or none, or a group, prints as before; Institution Dashboard, Task 17).
	 *                    A group also takes hint (the question's help, muted under the legend), group_problem (its refusal
	 *                    sentence, under its options; the fieldset is then a field's wrapper too, for the refusal's look),
	 *                    both named by the fieldset's `aria-describedby` (the sentence first), and columns (true: the options
	 *                    in a grid of columns, a long list such as the application's languages), and fold (true: that grid
	 *                    in a closed fold, ticks_open(), with the refusal over it instead; a string: the same, and the words of
	 *                    its line while none is ticked, for a list that may stay empty). With none of them (or each
	 *                    '' or false), and for a checkbox alone, it prints as before (Institution Dashboard, Task 19).
	 *                    And another: one more box after the options, for an answer the list lacks, with a field of its own
	 *                    under them: name (what the box posts `1` under), label, ticked, and field (what field() takes). The
	 *                    fold's line names what the field holds, or the box's words, and a refused field opens the fold.
	 *                    assets/js/forms.js shows the field while the box is ticked; with no script it is always there.
	 * @return string Escaped markup.
	 */
	public static function choices( array $args ): string {
		$base    = (string) ( $args['id'] ?? '' );
		$name    = (string) ( $args['name'] ?? '' );
		$type    = isset( $args['type'] ) && 'radio' === $args['type'] ? 'radio' : 'checkbox';
		$legend  = (string) ( $args['legend'] ?? '' );
		$need    = (string) ( $args['need'] ?? '' );
		$options = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
		$checked = array_map(
			static function ( $value ) {
				return (string) $value;
			},
			is_array( $args['checked'] ?? null ) ? $args['checked'] : ( isset( $args['checked'] ) ? array( $args['checked'] ) : array() )
		);
		$alone   = '' === $legend && 'checkbox' === $type && 1 === count( $options );
		$problem = $alone ? (string) ( $args['problem'] ?? '' ) : '';

		$word = self::need_word( $need );

		$items = '';
		$named = array();
		foreach ( $options as $value => $option ) {
			$value  = (string) $value;
			$words  = is_array( $option ) ? (string) ( $option['label'] ?? '' ) : (string) $option;
			$hint   = is_array( $option ) ? (string) ( $option['hint'] ?? '' ) : '';
			$mail   = is_array( $option ) ? (string) ( $option['address'] ?? '' ) : '';
			$under  = '' !== $mail ? self::address( $mail ) : esc_html( $hint );
			$hint   = '' !== $mail ? $mail : $hint;
			$id     = $alone ? $base : self::choice_id( $base, $value );
			$attrs  = ' type="' . $type . '" class="wpcpm-ui-choice__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"';
			$ticked = in_array( $value, $checked, true );
			$locked = is_array( $option ) && ! empty( $option['locked'] );
			if ( $ticked ) {
				$attrs  .= ' checked';
				$named[] = $words;
			}
			if ( $locked ) {
				$attrs .= ' disabled';
			}
			if ( 'required' === $need && ( 'radio' === $type || $alone ) ) {
				$attrs .= ' required';
			}
			if ( '' !== $hint ) {
				$attrs .= ' aria-labelledby="' . esc_attr( $id . '-words' ) . '"';
			}
			if ( '' !== trim( $problem ) ) {
				// A checkbox alone, refused: said as a box is, its sentence first, then its hint.
				$attrs .= WPCPM_Form_Errors::attrs( $id, $problem, '' !== $hint ? $id . '-hint' : '' );
			} elseif ( '' !== $hint ) {
				$attrs .= ' aria-describedby="' . esc_attr( $id . '-hint' ) . '"';
			}
			$items .= '<label class="wpcpm-ui-choice" for="' . esc_attr( $id ) . '"><input' . $attrs . '><span class="wpcpm-ui-choice__text">'
				. '<span class="wpcpm-ui-choice__words" id="' . esc_attr( $id . '-words' ) . '">' . esc_html( $words ) . ( $alone ? self::need_gap( $word ) : '' ) . '</span>'
				. ( '' !== $hint ? '<span class="wpcpm-ui-choice__hint' . ( '' !== $mail ? ' wpcpm-ui-choice__address' : '' ) . '" id="' . esc_attr( $id . '-hint' ) . '">' . $under . '</span>' : '' )
				. '</span>'
				// A disabled box posts nothing, so a ticked one says so beside it. Inside the label, so the options stay
				// neighbors and keep the room between them.
				. ( $locked && $ticked ? '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">' : '' )
				. '</label>';
		}

		$another = isset( $args['another'] ) && is_array( $args['another'] ) ? $args['another'] : array();
		$own     = '';
		if ( array() !== $another ) {
			$id     = self::choice_id( $base, 'another' );
			$words  = (string) ( $another['label'] ?? '' );
			$typed  = trim( (string) ( $another['field']['value'] ?? '' ) );
			$items .= '<label class="wpcpm-ui-choice" for="' . esc_attr( $id ) . '"><input type="checkbox" class="wpcpm-ui-choice__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) ( $another['name'] ?? '' ) ) . '" value="1" data-wpcpm-another' . ( ! empty( $another['ticked'] ) ? ' checked' : '' ) . '><span class="wpcpm-ui-choice__text">'
				. '<span class="wpcpm-ui-choice__words" id="' . esc_attr( $id . '-words' ) . '">' . esc_html( $words ) . '</span></span></label>';
			$own    = '<div class="wpcpm-ui-choices__another" data-wpcpm-another-name>' . self::field( $another['field'] ?? array() ) . '</div>';
			if ( ! empty( $another['ticked'] ) ) {
				$named[] = '' !== $typed ? $typed : $words;
			}
		}

		if ( $alone ) {
			// Refused, it is a field's wrapper too, so its sentence takes the field's refusal look (parts.css).
			return '<div class="wpcpm-ui-choices wpcpm-ui-choices--alone' . ( '' !== trim( $problem ) ? ' wpcpm-ui-field' : '' ) . '">' . $items . WPCPM_Form_Errors::problem( $base, $problem ) . '</div>';
		}

		// A group's help and refusal (Task 19), the refusal said first, as a box's are.
		$hint      = (string) ( $args['hint'] ?? '' );
		$refused   = (string) ( $args['group_problem'] ?? '' );
		$columns   = ! empty( $args['columns'] );
		$described = array();
		if ( '' !== trim( $refused ) ) {
			$described[] = WPCPM_Form_Errors::problem_id( $base );
		}
		if ( '' !== $hint ) {
			$described[] = $base . '-hint';
		}

		$fold    = $columns && ! empty( $args['fold'] );
		$problem = WPCPM_Form_Errors::problem( $base, $refused );
		$items   = ( $columns ? '<div class="wpcpm-ui-choices__grid">' . $items . '</div>' : $items ) . $own;
		if ( $fold ) {
			$open  = '' !== $problem || '' !== trim( (string) ( $another['field']['problem'] ?? '' ) );
			$items = self::ticks_open( $named, $open, '', is_string( $args['fold'] ) ? $args['fold'] : '' ) . $items . self::ticks_close();
		}

		return '<fieldset class="wpcpm-ui-choices' . ( $columns ? ' wpcpm-ui-choices--columns' : '' ) . ( '' !== trim( $refused ) ? ' wpcpm-ui-field' : '' ) . '"'
			. ( array() !== $described ? ' aria-describedby="' . esc_attr( implode( ' ', $described ) ) . '"' : '' ) . '>'
			. ( '' !== $legend ? '<legend class="wpcpm-ui-choices__legend">' . esc_html( $legend ) . self::need_gap( $word ) . '</legend>' : '' )
			. ( '' !== $hint ? '<p class="wpcpm-ui-field__hint" id="' . esc_attr( $base . '-hint' ) . '">' . esc_html( $hint ) . '</p>' : '' )
			. ( $fold ? $problem . $items : $items . $problem ) . '</fieldset>';
	}

	/**
	 * Open the fold a long list of boxes stands in, its line saying what is ticked: "English, Polish", or "Choose at least
	 * one". The boxes are in the page whatever a browser runs, so they are reached and sent with no script; with it,
	 * assets/js/forms.js writes the line again at each tick. A refused list is drawn open, and its sentence goes before the
	 * fold, where it is read with the fold closed too. The public forms draw theirs here as well: application.css holds
	 * their look.
	 *
	 * @param string[] $ticked The words of what is ticked, in the list's order.
	 * @param bool     $open   Whether it is drawn open.
	 * @param string   $id     The question's id, where no fieldset names the line: it is then named by the question's
	 *                         label, `<id>-label`, and its own words. '' where one does.
	 * @param string   $none   The line's words while none is ticked, for a list that may stay empty. '' asks for a choice.
	 * @return string Escaped markup; ticks_close() ends it.
	 */
	public static function ticks_open( array $ticked, bool $open = false, string $id = '', string $none = '' ): string {
		$none   = '' !== $none ? $none : __( 'Choose at least one', 'wpcredits-program-manager' );
		$ticked = array_diff( array_map( 'trim', $ticked ), array( '' ) );

		return '<details class="wpcpm-ui-ticks" data-wpcpm-ticks="' . esc_attr( $none ) . '"' . ( $open ? ' open' : '' ) . '>'
			. '<summary class="wpcpm-ui-ticks__line"' . ( '' !== $id ? ' aria-labelledby="' . esc_attr( $id . '-label ' . $id . '-ticks' ) . '"' : '' ) . '>'
			. '<span class="wpcpm-ui-ticks__words"' . ( '' !== $id ? ' id="' . esc_attr( $id . '-ticks' ) . '"' : '' ) . ' data-wpcpm-ticks-words>' . esc_html( array() !== $ticked ? implode( ', ', $ticked ) : $none ) . '</span>'
			. '<span class="wpcpm-ui-ticks__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span></summary><div class="wpcpm-ui-ticks__boxes">';
	}

	/**
	 * Close the fold ticks_open() opened.
	 *
	 * @return string
	 */
	public static function ticks_close(): string {
		return '</div></details>';
	}

	/**
	 * The id choices() gives one option of a group: the group's id, a hyphen, and the option's value with anything but
	 * letters, digits, hyphens and underscores left out, or a short hash of a value that has none of them, such as a name in
	 * another script. Public, so an outcome that leads to a group's first option names the id the group draws (Institution
	 * Dashboard, Task 20).
	 *
	 * @param string $base  The group's id.
	 * @param string $value The option's value.
	 * @return string
	 */
	public static function choice_id( string $base, string $value ): string {
		$kept = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $value );

		return $base . '-' . ( '' === $kept && '' !== $value ? substr( md5( $value ), 0, 8 ) : $kept );
	}

	/**
	 * The file box (design 2.4, "File box"; 3.2, job 3): the field's label, Required or Optional in words after it,
	 * the browser's own file control, then a row holding the secondary button "Choose a file" and the chosen file's
	 * name beside it ("No file chosen" until one is), the hint and the refusal under them as field() prints them.
	 *
	 * The button and the name are printed `hidden`, so with no script the browser's own control shows and works as
	 * today. The parts' script reveals them, clips the control (never `display: none`, so its label, `required`, the
	 * browser's refusal and the upload are the control's as before), opens the control from the button and writes
	 * the chosen name, reading "No file chosen" back from this markup when the choice is cleared. One file: no
	 * `multiple`.
	 *
	 * @param array $args id, name, label (required); accept (the control's, '' for none), need (required, optional
	 *                    or ''; required prints `required` on the control alone), hint, problem (the refusal
	 *                    sentence, '' for none), attrs (data-* attributes for the control; anything else is not
	 *                    printed).
	 * @return string Escaped markup.
	 */
	public static function file( array $args ): string {
		$id      = (string) ( $args['id'] ?? '' );
		$need    = (string) ( $args['need'] ?? '' );
		$accept  = (string) ( $args['accept'] ?? '' );
		$hint    = (string) ( $args['hint'] ?? '' );
		$problem = (string) ( $args['problem'] ?? '' );
		$hint_id = '' !== $hint ? $id . '-hint' : '';

		$control = '<input class="wpcpm-ui-file__input" type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) ( $args['name'] ?? '' ) ) . '"';
		if ( '' !== $accept ) {
			$control .= ' accept="' . esc_attr( $accept ) . '"';
		}
		if ( 'required' === $need ) {
			$control .= ' required';
		}
		if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
			foreach ( $args['attrs'] as $attr => $value ) {
				if ( 1 === preg_match( '/^data-[a-z0-9-]+$/', (string) $attr ) ) {
					$control .= ' ' . $attr . '="' . esc_attr( (string) $value ) . '"';
				}
			}
		}
		$control .= WPCPM_Form_Errors::attrs( $id, $problem, $hint_id ) . '>';

		$word = self::need_word( $need );

		self::enqueue_script();

		$out = '<div class="wpcpm-ui-field wpcpm-ui-file"><label class="wpcpm-ui-field__label" for="' . esc_attr( $id ) . '">' . esc_html( (string) ( $args['label'] ?? '' ) ) . self::need_gap( $word ) . '</label>'
			. $control
			. '<span class="wpcpm-ui-file__row"><button type="button" class="wpcpm-btn wpcpm-btn--secondary wpcpm-ui-file__choose" hidden aria-controls="' . esc_attr( $id ) . '">' . esc_html__( 'Choose a file', 'wpcredits-program-manager' ) . '</button>'
			. '<span class="wpcpm-ui-file__name" aria-live="polite" hidden>' . esc_html__( 'No file chosen', 'wpcredits-program-manager' ) . '</span></span>';
		if ( '' !== $hint ) {
			$out .= '<p class="wpcpm-ui-field__hint" id="' . esc_attr( $hint_id ) . '">' . esc_html( $hint ) . '</p>';
		}
		return $out . WPCPM_Form_Errors::problem( $id, $problem ) . '</div>';
	}

	/**
	 * The Decide area (design 2.6): a heading, one action row holding every decision, and for each decision that
	 * takes a note one panel under the row.
	 *
	 * The server prints everything a decision needs, so the page works with no script: a decision with no note
	 * is its whole form in the row; a decision with a note is an opener in the row, printed `hidden`, and its
	 * panel after the row, printed open, with its form, its fields, the confirming button and a Cancel printed
	 * `hidden`. The parts' script reveals the openers and Cancels and folds the panels, except one marked
	 * `data-wpcpm-open`. Every id the helper prints starts with the area's id; a field's id is the caller's and
	 * must be unique per item (`{field name}-{item id}`); a field's `name` is printed as the caller gave it.
	 *
	 * Refused, and said through `_doing_it_wrong()`: an area whose id is empty or holds anything but letters,
	 * digits, hyphens and underscores (nothing is printed); a decision whose key, after `sanitize_key()`, is
	 * empty or already used in the area (that decision is left out). The row is printed in one order whatever the
	 * caller's: primary, then secondary, then danger (any other kind last), each kind in the order given; the panels
	 * follow their decisions. Only one panel is open: the first decision in that order with `open` keeps it.
	 *
	 * @param array $args id (the area's id, unique per item, as `wpcpm-decide-app-123`), title (default
	 *                    "Decide", '' prints no heading), level (the heading's, h4 by default), says (plain text, '' for none, or a
	 *                    list of them, each a paragraph: what the buttons that act from the row do and who gets an email,
	 *                    printed over the row, so it is read before any of them is pressed; a decision with a panel says
	 *                    its own there), side, decisions: a list, each with key
	 *                    (unique in the area, normalised by sanitize_key()), label (the opener or the button),
	 *                    kind (primary, secondary, danger), form_attrs (the form's class, method, action, enctype
	 *                    and data-* attributes, printed as given; true prints a bare attribute; no id: the form
	 *                    needs none), hidden (a callable that prints the form's hidden inputs; nonce() gives a
	 *                    nonce field with no id), fields (markup from field(), '' for no note), confirm_label (the
	 *                    act in full on the panel's button, '' keeps label), confirm (the browser question on the
	 *                    submit), submit_name, submit_value, open (the panel holds kept typing or a refusal),
	 *                    panel (the key of another decision with a note whose panel and form this one shares;
	 *                    its own form_attrs, hidden and fields are then not used). In a shared panel each
	 *                    opener and each submit carries `data-wpcpm-for` its decision's key; the script shows
	 *                    only the pressed opener's submit and posts the shown one whatever the browser picks,
	 *                    so a shared panel may hold any field, a one-line box included. Each decision may also give
	 *                    cancel_label (the words of its panel's dismissing button, '' keeps "Cancel"; on a shared panel
	 *                    the owner's alone are used). The area may give context (plain text naming the item, such as an
	 *                    event's title, '' for none): printed as screen-reader text on every opener and on every submit
	 *                    that acts at once, never on a panel's confirming button or its dismissing button. waits (bool):
	 *                    the item waits for the reader's decision, so the area is an orange notice with a tag beside its
	 *                    heading (1.123.174), on the item's own page and in an opened row of a queue (1.123.175); not for
	 *                    one that waits for somebody else.
	 * @return string Escaped markup, or '' when the area's id is refused.
	 */
	public static function decide( array $args ): string {
		$base = (string) ( $args['id'] ?? '' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]+\z/', $base ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'A Decide area needs an id of letters, digits, hyphens and underscores, unique per item.', 'wpcredits-program-manager' ), '1.123.92' );
			return '';
		}
		$title   = isset( $args['title'] ) ? (string) $args['title'] : __( 'Decide', 'wpcredits-program-manager' );
		$side    = self::side( $args );
		$context = (string) ( $args['context'] ?? '' );

		// The decisions, each key normalised; one with no key or a key already used is left out.
		$decisions = array();
		$used      = array();
		foreach ( ( isset( $args['decisions'] ) && is_array( $args['decisions'] ) ? $args['decisions'] : array() ) as $decision ) {
			if ( ! is_array( $decision ) ) {
				continue;
			}
			$key = sanitize_key( (string) ( $decision['key'] ?? '' ) );
			if ( '' === $key || isset( $used[ $key ] ) ) {
				_doing_it_wrong( __METHOD__, esc_html__( 'Each decision in a Decide area needs a key of its own.', 'wpcredits-program-manager' ), '1.123.92' );
				continue;
			}
			$used[ $key ]      = true;
			$decision['key']   = $key;
			$decision['panel'] = sanitize_key( (string) ( $decision['panel'] ?? '' ) );
			$decisions[]       = $decision;
		}

		// One order for every row (design 2.5, 2.6): the primary first, then the secondary, then the red ones, each kind
		// in the order the caller gave it. The panels follow their decisions, so they take the same order.
		$rank = array(
			'primary'   => 0,
			'secondary' => 1,
			'danger'    => 2,
		);
		foreach ( $decisions as $i => $decision ) {
			$decisions[ $i ]['_at'] = array( $rank[ (string) ( $decision['kind'] ?? 'primary' ) ] ?? 3, $i );
		}
		usort(
			$decisions,
			static function ( $a, $b ) {
				return $a['_at'] <=> $b['_at'];
			}
		);

		// Who owns a panel: a decision with a note that shares no other's, kept by its index. A decision naming
		// an owner shares that owner's panel and form; one naming anything else keeps its own (a panel if it has
		// a note, else the row). The panel's form is always its owner's, whatever the order of the list.
		$owner_at = array();
		foreach ( $decisions as $i => $decision ) {
			$key = $decision['key'];
			if ( '' !== (string) ( $decision['fields'] ?? '' ) && ( '' === $decision['panel'] || $decision['panel'] === $key ) ) {
				$owner_at[ $key ] = $i;
			}
		}
		$panel_of = array();
		foreach ( $decisions as $i => $decision ) {
			$key = $decision['key'];
			if ( isset( $owner_at[ $key ] ) ) {
				$panel_of[ $i ] = $key;
			} elseif ( '' !== $decision['panel'] && isset( $owner_at[ $decision['panel'] ] ) ) {
				$panel_of[ $i ] = $decision['panel'];
			} elseif ( '' !== (string) ( $decision['fields'] ?? '' ) ) {
				$owner_at[ $key ] = $i;
				$panel_of[ $i ]   = $key;
			}
		}
		// One panel open at most: the first listed decision with a panel and `open` keeps it.
		$opened = false;
		foreach ( $decisions as $i => $decision ) {
			$decisions[ $i ]['open'] = ! $opened && isset( $panel_of[ $i ] ) && ! empty( $decision['open'] );
			$opened                  = $opened || $decisions[ $i ]['open'];
		}
		$owners = array_fill_keys( array_keys( $owner_at ), array() );
		foreach ( $panel_of as $i => $owner ) {
			$owners[ $owner ][] = $i;
		}

		$submit = function ( array $decision, bool $in_panel, bool $shared ) use ( $side, $context ): string {
			$label = (string) ( $decision['label'] ?? '' );
			if ( $in_panel && '' !== (string) ( $decision['confirm_label'] ?? '' ) ) {
				$label = (string) $decision['confirm_label'];
			}
			return self::button(
				array(
					'label'   => $label,
					'kind'    => (string) ( $decision['kind'] ?? 'primary' ),
					'name'    => (string) ( $decision['submit_name'] ?? '' ),
					'value'   => (string) ( $decision['submit_value'] ?? '' ),
					'confirm' => (string) ( $decision['confirm'] ?? '' ),
					'data'    => $shared ? array( 'wpcpm-for' => (string) ( $decision['key'] ?? '' ) ) : array(),
					// The item is named on a submit in the row alone: a panel's buttons sit under its opener.
					'context' => $in_panel ? '' : $context,
					'side'    => $side,
				)
			);
		};

		$row = '';
		foreach ( $decisions as $i => $decision ) {
			if ( ! isset( $panel_of[ $i ] ) ) {
				$row .= self::form( $decision, $submit( $decision, false, false ) );
				continue;
			}
			$row .= self::button(
				array(
					'label'    => (string) ( $decision['label'] ?? '' ),
					'kind'     => (string) ( $decision['kind'] ?? 'primary' ),
					'type'     => 'button',
					'controls' => $base . '-' . $panel_of[ $i ] . '-panel',
					'expanded' => ! empty( $decision['open'] ),
					'hidden'   => true,
					// An opener of a shared panel names its decision, as its submit does, so the script pairs them.
					'data'     => count( $owners[ $panel_of[ $i ] ] ) > 1 ? array( 'wpcpm-for' => (string) $decision['key'] ) : array(),
					'context'  => $context,
					'side'     => $side,
				)
			);
		}

		$panels = '';
		foreach ( $owners as $key => $members ) {
			$owner   = $decisions[ $owner_at[ $key ] ];
			$shared  = count( $members ) > 1;
			$open    = false;
			$buttons = array();
			foreach ( $members as $i ) {
				$open      = $open || ! empty( $decisions[ $i ]['open'] );
				$buttons[] = $submit( $decisions[ $i ], true, $shared );
			}
			$buttons[] = self::button(
				array(
					'label'  => '' !== (string) ( $owner['cancel_label'] ?? '' ) ? (string) $owner['cancel_label'] : __( 'Cancel', 'wpcredits-program-manager' ),
					'kind'   => 'quiet',
					'type'   => 'button',
					'hidden' => true,
					'data'   => array( 'wpcpm-cancel' => true ),
					'side'   => $side,
				)
			);

			$body    = (string) $owner['fields'] . self::actions( $buttons );
			$panels .= '<div class="wpcpm-ui-panel" id="' . esc_attr( $base . '-' . $key . '-panel' ) . '" data-wpcpm-panel' . ( $open ? ' data-wpcpm-open' : '' ) . '>'
				. self::form( $owner, $body ) . '</div>';
		}

		if ( ! empty( $owners ) ) {
			self::enqueue_script();
		}

		$says = '';
		foreach ( (array) ( $args['says'] ?? '' ) as $words ) {
			$says .= '' !== (string) $words ? self::intro( (string) $words ) : '';
		}

		$waits = ! empty( $args['waits'] );
		$head  = '' !== $title ? self::heading( $title, (string) ( $args['level'] ?? 'h4' ) ) : '';
		$head  = $waits ? self::waits_head( $head ) : $head;

		return '<div class="wpcpm-ui-decide' . ( $waits ? ' wpcpm-ui-decide--waits' : '' ) . '" id="' . esc_attr( $base ) . '">' . $head
			. $says
			. '<div class="wpcpm-ui-actions">' . $row . '</div>' . $panels . '</div>';
	}

	/**
	 * The top of an orange notice: a heading, or nothing, and the tag that says it in words.
	 *
	 * @param string $head Escaped heading, or ''.
	 * @return string Escaped markup.
	 */
	private static function waits_head( string $head ): string {
		return '<div class="wpcpm-ui-decide__head">' . $head . self::state_tag( 'todo', __( 'Needs you', 'wpcredits-program-manager' ) ) . '</div>';
	}

	/**
	 * The orange notice of a decision that is no Decide area: a button of a form that stands elsewhere on the page, as
	 * Approve this report is (1.123.175).
	 *
	 * @param string $html Escaped markup: what the decision does, and its buttons.
	 * @return string Escaped markup.
	 */
	public static function waits( string $html ): string {
		return '<div class="wpcpm-ui-decide wpcpm-ui-decide--waits">' . self::waits_head( '' ) . $html . '</div>';
	}

	/**
	 * One decision's form: its attributes as given, its hidden inputs, then the markup after them.
	 *
	 * @param array  $decision A decision as decide() takes it.
	 * @param string $inner    Escaped markup: the fields and the buttons.
	 * @return string Markup; the hidden inputs are the caller's callable's, printed as it prints them.
	 */
	private static function form( array $decision, string $inner ): string {
		$attrs = '';
		foreach ( ( isset( $decision['form_attrs'] ) && is_array( $decision['form_attrs'] ) ? $decision['form_attrs'] : array() ) as $name => $value ) {
			$name = (string) $name;
			// No id: the area's ids all start with the area's own, and a form needs none.
			if ( 1 !== preg_match( '/^(class|method|action|enctype|data-[a-z0-9-]+)\z/', $name ) || false === $value || null === $value ) {
				continue;
			}
			if ( true === $value ) {
				$attrs .= ' ' . $name;
			} else {
				$attrs .= ' ' . $name . '="' . ( 'action' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value ) ) . '"';
			}
		}

		$hidden = '';
		if ( isset( $decision['hidden'] ) && is_callable( $decision['hidden'] ) ) {
			ob_start();
			try {
				call_user_func( $decision['hidden'] );
			} finally {
				// A callable that throws still gives the buffer back; the exception travels on.
				$hidden = (string) ob_get_clean();
			}
		}
		return '<form' . $attrs . '>' . $hidden . $inner . '</form>';
	}

	/**
	 * A form's nonce field and, when asked, its referer field, with no id attribute.
	 *
	 * WordPress's own `wp_nonce_field()` prints `id` equal to the field's name, so two forms in one Decide area
	 * (a row form and a panel form) would repeat that id on the page. This prints the same name and value
	 * without it; `wp_referer_field()` prints no id.
	 *
	 * @param string $action  The nonce's action.
	 * @param string $name    The field's name.
	 * @param bool   $referer Whether to add the referer field.
	 * @return string Escaped markup.
	 */
	public static function nonce( string $action, string $name = '_wpnonce', bool $referer = true ): string {
		$out = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
		return $out . ( $referer ? (string) wp_referer_field( false ) : '' );
	}

	/**
	 * The plugin's own data attributes on a control.
	 *
	 * @param mixed $data Name (without `data-`) to value; true prints a bare attribute, false or null none.
	 * @return string Escaped attributes, each with its leading space.
	 */
	private static function data_attrs( $data ): string {
		$out = '';
		foreach ( ( is_array( $data ) ? $data : array() ) as $name => $value ) {
			$name = (string) $name;
			if ( 1 !== preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*\z/', $name ) || false === $value || null === $value ) {
				continue;
			}
			$out .= ' data-' . $name . ( true === $value ? '' : '="' . esc_attr( (string) $value ) . '"' );
		}
		return $out;
	}

	/**
	 * A tag from an array of `words` and `tone`, and its `title` and `icon` when it has them (Task 20), or '' when there
	 * are no words.
	 *
	 * @param mixed $tag An array with words and tone, or anything else for none.
	 * @return string Escaped markup.
	 */
	private static function tag_from( $tag ): string {
		if ( ! is_array( $tag ) || '' === (string) ( $tag['words'] ?? '' ) ) {
			return '';
		}
		return self::tag( (string) $tag['words'], (string) ( $tag['tone'] ?? '' ), (string) ( $tag['title'] ?? '' ), (string) ( $tag['icon'] ?? '' ) );
	}

	/**
	 * The facts of an item or a row: each a plain string (escaped) or `array( 'html' => ... )` (printed as given).
	 *
	 * @param mixed $facts The list.
	 * @return string Escaped markup, one span per fact.
	 */
	private static function facts_html( $facts ): string {
		$out = '';
		foreach ( ( is_array( $facts ) ? $facts : array() ) as $fact ) {
			$html = is_array( $fact ) ? (string) ( $fact['html'] ?? '' ) : esc_html( (string) $fact );
			if ( '' !== $html ) {
				$out .= '<span class="wpcpm-ui-item__fact">' . $html . '</span>';
			}
		}
		return $out;
	}

	/**
	 * The inner markup of a fold's head (design 2.3), for both sizes.
	 *
	 * A card head: the title and the phrase, the end group (tag, cue, help slot) and one chevron, or the
	 * external-link icon when the row leaves. An inner head: the title with an optional second piece, and the
	 * chevron.
	 *
	 * @param array $args size (card or inner), title, title_id, phrase, count (printed only when there is no
	 *                    phrase), tag (words, tone), cue, help_slot (bool), leaves (bool), picks (true for a card whose
	 *                    rows are selected for a `pick_bar()`: a place for how many of them are, which `parts.js`
	 *                    fills), second.
	 * @return string Escaped markup.
	 */
	public static function fold_head( array $args ): string {
		$title = esc_html( (string) ( $args['title'] ?? '' ) );
		$icon  = ! empty( $args['leaves'] )
			? '<span class="wpcpm-ui-fold__ext" aria-hidden="true">' . WPCPM_Icons::svg( 'external', 20 ) . '</span>'
			: '<span class="wpcpm-ui-fold__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span>';

		if ( isset( $args['size'] ) && 'inner' === $args['size'] ) {
			return self::inner_head( $title, esc_html( (string) ( $args['second'] ?? '' ) ), $icon );
		}

		$title_id = (string) ( $args['title_id'] ?? '' );
		$phrase   = (string) ( $args['phrase'] ?? '' );
		// The heading is a direct child of the summary, and the phrase follows it as a sibling.
		$lead = '<h3 class="wpcpm-ui-fold__title"' . ( '' !== $title_id ? ' id="' . esc_attr( $title_id ) . '"' : '' ) . '>' . $title . '</h3>';
		if ( '' !== $phrase ) {
			$lead .= '<span class="wpcpm-ui-fold__phrase">' . esc_html( $phrase ) . '</span>';
		} elseif ( isset( $args['count'] ) && '' !== (string) $args['count'] ) {
			$lead .= '<span class="wpcpm-ui-count">' . esc_html( (string) $args['count'] ) . '</span>';
		}

		$end = self::tag_from( $args['tag'] ?? null );
		if ( ! empty( $args['picks'] ) ) {
			$end = '<span class="wpcpm-ui-fold__picked" data-wpcpm-picked-here="' . esc_attr( self::picked_words( 0 ) ) . '"></span>' . $end;
		}
		if ( isset( $args['cue'] ) && '' !== (string) $args['cue'] ) {
			$end .= '<span class="wpcpm-ui-fold__cue" aria-hidden="true">' . esc_html( (string) $args['cue'] ) . '</span>';
		}
		if ( ! empty( $args['help_slot'] ) ) {
			$end .= '<span class="wpcpm-ui-fold__help-slot" aria-hidden="true"></span>';
		}
		return $lead . '<span class="wpcpm-ui-fold__end">' . $end . '</span>' . $icon;
	}

	/**
	 * An inner head's markup (design 2.3), the one builder of it: the portrait's box when there is one, the text column (the
	 * title, and the second piece when there is one), the tag at the end when there is one, then the icon. The sheet
	 * places the second piece: in the one-row form of a head with no portrait on the title's line, 12px after it, so the
	 * head is 44px, and under it where the line is too short; in the stacked form, and beside a portrait, under the title,
	 * 2px apart (Gate B round 2, F1). Every argument is printed as given: the callers escape it.
	 *
	 * @param string $title    The title, escaped.
	 * @param string $second   The second piece, escaped, or ''.
	 * @param string $icon     The chevron's (or the leaving icon's) markup.
	 * @param string $portrait The portrait's markup, escaped, or ''.
	 * @param string $tag      tag()'s markup, or ''.
	 * @param bool   $said     Whether the title is seen as a link beside the fold: here it keeps its room, and is read.
	 * @return string Markup.
	 */
	private static function inner_head( string $title, string $second, string $icon, string $portrait = '', string $tag = '', bool $said = false ): string {
		return ( '' !== $portrait ? '<span class="wpcpm-ui-fold__portrait">' . $portrait . '</span>' : '' )
			. '<span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title' . ( $said ? ' wpcpm-ui-fold__title--said' : '' ) . '">' . $title . '</span>'
			. ( '' !== $second ? '<span class="wpcpm-ui-fold__second">' . $second . '</span>' : '' )
			. '</span>' . ( '' !== $tag ? '<span class="wpcpm-ui-fold__end">' . $tag . '</span>' : '' ) . $icon;
	}

	/**
	 * The initials a portrait's box shows for a person with no photo: the first character of the name as a reader sees
	 * it (a grapheme cluster: a letter and its combining marks together), or '' for no name.
	 *
	 * @param string $name The name.
	 * @return string Plain text, not escaped.
	 */
	public static function initials( string $name ): string {
		// A name that starts with a combining mark or a zero-width joiner (a typing slip, a pasted name) would give a lone
		// mark as its first character: they are skipped, with any space after them (Institution Dashboard, Task 16).
		$name = trim( (string) preg_replace( '/^[\p{M}\x{200D}]+/u', '', trim( $name ) ) );
		if ( '' === $name ) {
			return '';
		}
		if ( function_exists( 'grapheme_substr' ) ) {
			$first = grapheme_substr( $name, 0, 1 );
			if ( is_string( $first ) && '' !== $first ) {
				return $first;
			}
		}
		if ( 1 === preg_match( '/^\X/u', $name, $m ) ) {
			return $m[0];
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
	}

	/**
	 * Open an inner fold (design 2.3); inner_close() closes it.
	 *
	 * @param array $args Plain text, escaped here: title, second, initials (drawn in the portrait's box when there is no
	 *                    portrait; WPCPM_UI::initials() gives them from a name). Printed as given, so the caller must
	 *                    escape them: portrait (a 44px photo's markup, before the text column), title_html and
	 *                    second_html (in place of title and second: a name through breakable(), dates whole), tag
	 *                    (tag()'s markup, at the head's end). None of them may hold a link, a button or a field: the
	 *                    head is a button itself, and a screen reader may never say one that stands in it. Also open
	 *                    (bool), id and data (the plugin's own data attributes on the disclosure, as button() takes
	 *                    them: the Student Report Card's fetch hook, Task 16). With none of portrait, initials,
	 *                    title_html, second_html, tag and data (or each empty), the fold prints exactly what it printed
	 *                    before (Institution Dashboard, Task 15).
	 *                    href: the address of a title that is a link, such as a student's name. The link then stands
	 *                    first, beside the fold, drawn where the title is (`parts.css`, a tag without an icon), and the
	 *                    head says the title to a screen reader. Close such a fold with inner_close( true ).
	 * @return string Escaped markup, given the caller escaped the markup it passed.
	 */
	public static function inner_open( array $args ): string {
		$id       = (string) ( $args['id'] ?? '' );
		$portrait = (string) ( $args['portrait'] ?? '' );
		$initials = (string) ( $args['initials'] ?? '' );
		if ( '' === $portrait && '' !== $initials ) {
			$portrait = '<span class="wpcpm-ui-fold__initials" aria-hidden="true">' . esc_html( $initials ) . '</span>';
		}
		$title  = (string) ( $args['title_html'] ?? '' );
		$title  = '' !== $title ? $title : esc_html( (string) ( $args['title'] ?? '' ) );
		$second = (string) ( $args['second_html'] ?? '' );
		$second = '' !== $second ? $second : esc_html( (string) ( $args['second'] ?? '' ) );
		$tag    = (string) ( $args['tag'] ?? '' );
		$href   = (string) ( $args['href'] ?? '' );
		$name   = '';

		if ( '' !== $href ) {
			// The tag's words again, kept empty for a reader and drawn unseen by the sheet: a long name wraps before the tag.
			$words = trim( wp_strip_all_tags( $tag ) );
			$name  = '<div class="wpcpm-ui-fold--inner wpcpm-ui-fold-named' . ( '' !== $portrait ? ' wpcpm-ui-fold-named--portrait' : '' ) . '">'
				. '<span class="wpcpm-ui-fold__title wpcpm-ui-fold__name' . ( '' === $second ? ' wpcpm-ui-fold__name--alone' : '' ) . '"><a href="' . esc_url( $href ) . '">' . $title . '</a>'
				. ( '' !== $words ? '<span class="wpcpm-status wpcpm-ui-fold__room" data-words="' . esc_attr( $words ) . '"></span>' : '' ) . '</span>';
		}

		return $name . '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner' . ( '' !== $portrait ? ' wpcpm-ui-fold--portrait' : '' ) . '"' . ( ! empty( $args['open'] ) ? ' open' : '' ) . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . self::data_attrs( $args['data'] ?? array() ) . '>'
			. '<summary class="wpcpm-ui-fold__head">' . self::inner_head(
				$title,
				$second,
				'<span class="wpcpm-ui-fold__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span>',
				$portrait,
				$tag,
				'' !== $href
			) . '</summary><div class="wpcpm-ui-fold__body">';
	}

	/**
	 * A card fold's foot (design 2.3): the line a card's body ends with, the way to the card's home, after a hairline.
	 *
	 * @param string $href    The address.
	 * @param string $label   The link's words.
	 * @param string $context Words that follow the label inside the link for a screen reader alone, '' for none; the
	 *                        space before them sits inside the hidden span, so the line reads the same to everyone who
	 *                        sees it.
	 * @return string Escaped markup.
	 */
	public static function fold_foot( string $href, string $label, string $context = '' ): string {
		$context = trim( $context );
		return '<p class="wpcpm-ui-fold__foot"><a href="' . esc_url( $href ) . '">' . esc_html( $label )
			. ( '' === $context ? '' : '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>' ) . '</a></p>';
	}

	/**
	 * A card's help link ("How to do this", `WPCPM_Guide_Jobs::link()`'s markup) as a fold prints it: the part's own
	 * class added after the link's, so the part's look decides by weight wherever the old sheet loads (task V1,
	 * ruling 3). Anything that does not start as the guide's link is given back as it came.
	 *
	 * @param string $link The link's markup, escaped.
	 * @return string Escaped markup.
	 */
	public static function help_link( string $link ): string {
		return (string) preg_replace( '/^<a class="wpcpm-job-link"/', '<a class="wpcpm-job-link wpcpm-ui-fold__help-link"', $link, 1 );
	}

	/**
	 * Open a card of a page whose cards hold what the reader came to change (the Settings page). It is always open, a
	 * fold's look with nothing to press in its head; or, on a page too long with every card open, it can be closed, and its
	 * head then says what it holds.
	 *
	 * @param array $args id (the card's anchor; its heading's id is it and `-title`), title, names (more classes), end
	 *                    (escaped markup at the head's right, for a card that is always open), folds (the card can be
	 *                    closed), phrase (what it holds, in its head) and open (it starts open), for one that folds.
	 * @return string Escaped markup.
	 */
	public static function card_open( array $args ): string {
		$id    = (string) ( $args['id'] ?? '' );
		$names = (string) ( $args['names'] ?? '' );
		$end   = (string) ( $args['end'] ?? '' );
		$card  = '<section class="wpcpm-ui-fold-card wpcpm-ui-card' . ( '' !== $names ? ' ' . esc_attr( $names ) : '' ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-title' ) . '">';

		if ( ! empty( $args['folds'] ) ) {
			return $card . '<details class="wpcpm-ui-fold"' . ( ! empty( $args['open'] ) ? ' open' : '' ) . '><summary class="wpcpm-ui-fold__head">'
				. self::fold_head(
					array(
						'title'    => (string) ( $args['title'] ?? '' ),
						'title_id' => $id . '-title',
						'phrase'   => (string) ( $args['phrase'] ?? '' ),
					)
				) . '</summary><div class="wpcpm-ui-fold__body">';
		}

		return $card
			. '<div class="wpcpm-ui-fold"><div class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title" id="' . esc_attr( $id . '-title' ) . '">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</h3>'
			. ( '' !== $end ? '<span class="wpcpm-ui-fold__end">' . $end . '</span>' : '' )
			. '</div><div class="wpcpm-ui-fold__body">';
	}

	/**
	 * Close a card opened by `card_open()`.
	 *
	 * @param bool $folds Whether it was opened as a card that can be closed.
	 * @return string Markup.
	 */
	public static function card_close( bool $folds = false ): string {
		return $folds ? '</div></details></section>' : '</div></div></section>';
	}

	/**
	 * Close an inner fold.
	 *
	 * @param bool $named Whether it was opened with an address, its title a link beside the fold.
	 * @return string Markup.
	 */
	public static function inner_close( bool $named = false ): string {
		return '</div></details>' . ( $named ? '</div>' : '' );
	}

	/**
	 * Open a run of inner folds as a list (Task 28, W6): a list whose items are the folds, so a screen reader hears how
	 * many there are and moves from one to the next, as a list of people on the live page is heard. Each fold sits in an
	 * item, `inner_item()` before it and `inner_item_close()` after; `inner_list_close()` closes the list. `role="list"`:
	 * the list is drawn with no bullets, and Safari with VoiceOver reads a list styled so as no list at all.
	 *
	 * The sheet holds what the one list drawn today needs, a list that is the last thing in its block, after a paragraph or
	 * a heading: its folds' hairlines shared, no gap between them, the block's 16px above it. Four rules of a bare run have
	 * no twin for the list yet and are owed when a list is first drawn beside one of them: a fold after a table and after
	 * an item, and a run followed by a Decide row or by a fold's foot (`parts.css`).
	 *
	 * @return string Markup.
	 */
	public static function inner_list(): string {
		return '<ul class="wpcpm-ui-folds" role="list">';
	}

	/**
	 * Open one item of a run of inner folds as a list.
	 *
	 * @return string Markup.
	 */
	public static function inner_item(): string {
		return '<li class="wpcpm-ui-folds__item">';
	}

	/**
	 * Close one item of a run of inner folds as a list.
	 *
	 * @return string Markup.
	 */
	public static function inner_item_close(): string {
		return '</li>';
	}

	/**
	 * Close a run of inner folds as a list.
	 *
	 * @return string Markup.
	 */
	public static function inner_list_close(): string {
		return '</ul>';
	}

	/**
	 * An item header (design 2.10): the name, its reference, then the tag and the facts.
	 *
	 * @param array $args name, href, mark (already escaped), ref, tag (words, tone), facts (strings, or
	 *                    `array( 'html' => ... )` for a link already escaped), level (h2 to h6; h4 by default),
	 *                    name_html (a name the caller built and escaped, such as a sentence with a linked name
	 *                    in it, printed as given in place of name, href and mark; '' for none), id (the title's
	 *                    id, '' for none), media (a photo's markup the caller built and escaped, drawn in a 44px box
	 *                    before the name and the facts; '' for none), initials (plain text, escaped here, drawn in that
	 *                    box when there is no media; WPCPM_UI::initials() gives them from a name). With neither media nor
	 *                    initials (or each ''), the header prints exactly what it printed before (Institution Dashboard,
	 *                    Task 16).
	 * @return string Escaped markup.
	 */
	public static function item_header( array $args ): string {
		$level = isset( $args['level'] ) && in_array( $args['level'], array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['level'] : 'h4';
		$name  = esc_html( (string) ( $args['name'] ?? '' ) );
		$href  = (string) ( $args['href'] ?? '' );
		$ref   = (string) ( $args['ref'] ?? '' );
		$built = (string) ( $args['name_html'] ?? '' );
		$id    = (string) ( $args['id'] ?? '' );
		$out   = '<' . $level . ' class="wpcpm-ui-item__title"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>'
			. ( '' !== $built ? $built : ( '' !== $href ? '<a href="' . esc_url( $href ) . '">' . $name . '</a>' : $name ) . (string) ( $args['mark'] ?? '' ) )
			. self::reference( $ref )
			. '</' . $level . '>';
		// The facts sit in one run that the sheet shifts and clips, so no middot starts a line (design 2.10).
		$facts = self::facts_html( $args['facts'] ?? array() );
		$line  = self::tag_from( $args['tag'] ?? null ) . ( '' !== $facts ? '<span class="wpcpm-ui-item__run">' . $facts . '</span>' : '' );
		$out  .= '' !== $line ? '<p class="wpcpm-ui-item__facts">' . $line . '</p>' : '';

		// A person's photo, or the first letter of their name when there is none, in a box before the name and its facts
		// (Institution Dashboard, Task 16: a student's card); with neither, the header is what it was.
		$media = self::media_box( (string) ( $args['media'] ?? '' ), (string) ( $args['initials'] ?? '' ) );

		return '' !== $media ? '<div class="wpcpm-ui-item__head">' . $media . '<div class="wpcpm-ui-item__lead">' . $out . '</div></div>' : $out;
	}

	/**
	 * The box a person's photo stands in, beside their name: in an item's header, and in the head of a page that is theirs.
	 *
	 * @param string $media    The photo's markup, escaped by the caller, or ''.
	 * @param string $initials Plain text drawn where there is no photo (`initials()`), or ''.
	 * @return string Escaped markup, or '' for neither.
	 */
	public static function media_box( string $media, string $initials = '' ): string {
		if ( '' === $media && '' !== $initials ) {
			$media = '<span class="wpcpm-ui-item__initials" aria-hidden="true">' . esc_html( $initials ) . '</span>';
		}

		return '' !== $media ? '<span class="wpcpm-ui-item__media">' . $media . '</span>' : '';
	}

	/**
	 * A record's reference or key, as an item header prints it beside a name and a table of details in a row of its own.
	 *
	 * @param string $ref The reference; '' prints nothing.
	 * @return string Escaped markup, or ''.
	 */
	public static function reference( string $ref ): string {
		return '' !== $ref ? '<code class="wpcpm-ui-item__ref">' . esc_html( $ref ) . '</code>' : '';
	}

	/**
	 * An item's line of facts on its own, for a block that is no item (the Institution Dashboard's head, its release's
	 * Task 6): the line item_header() prints under a title, the state's tag first where there is one, and a class of the
	 * caller's beside the part's.
	 * Each fact draws its own dot, so a missing one leaves no separator and no dot starts a line (design 2.10), at
	 * every width.
	 *
	 * @param array      $facts As item_header()'s: plain strings (escaped) or `array( 'html' => ... )` (printed as given).
	 * @param string     $names The caller's own class for the line, or ''.
	 * @param array|null $tag   As item_header()'s (words, tone), or null for none.
	 * @return string Escaped markup, or '' for no fact and no tag.
	 */
	public static function facts_line( array $facts, string $names = '', ?array $tag = null ): string {
		$html = self::facts_html( $facts );
		$line = self::tag_from( $tag ) . ( '' !== $html ? '<span class="wpcpm-ui-item__run">' . $html . '</span>' : '' );

		return '' !== $line ? '<p class="' . esc_attr( trim( 'wpcpm-ui-item__facts ' . $names ) ) . '">' . $line . '</p>' : '';
	}

	/**
	 * An item's article on the parts (design 2.10): the names it is known by, kept for its anchors and scripts, then
	 * the part's own class, which draws the line and the room between two items of one card.
	 *
	 * @param string $names The article's own classes (its type class, as `wpcpm-request wpcpm-request--details`), in
	 *                      their order.
	 * @param string $id    Its id, or '' for none.
	 * @return string Escaped markup, the article's opening tag; the caller closes it.
	 */
	public static function item_open( string $names, string $id = '' ): string {
		return '<article class="' . esc_attr( trim( $names . ' wpcpm-ui-item' ) ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
	}

	/**
	 * A note a person typed (an application's notes, a request's note from the school, an event's description),
	 * kept with its line breaks: one paragraph, the text escaped.
	 *
	 * @param string $text The note, as typed.
	 * @param string $tag  'blockquote' for words quoted from a person (printed as a quotation, the note's look); 'p', or
	 *                     anything else, prints the paragraph as before.
	 * @return string Escaped markup.
	 */
	public static function note( string $text, string $tag = 'p' ): string {
		// A person's words quoted (a student's released answer; the Institution Dashboard, Task 18) are a quotation, in
		// the note's look; anything else is the paragraph it always was.
		$tag = 'blockquote' === $tag ? 'blockquote' : 'p';
		return '<' . $tag . ' class="wpcpm-ui-note">' . esc_html( $text ) . '</' . $tag . '>';
	}

	/**
	 * Open a table (design 2.7): the colgroup when a column has a width, and the header (a key and value table
	 * has none: its label column is made of row headers the caller prints).
	 *
	 * @param array[] $columns Each: key, label ('' for an action column), kind (text, num, date, short,
	 *                         action), width ('' for auto), sort (a heading that sorts the list: href, the address a
	 *                         press goes to, and now, 'asc' or 'desc' on the column the list is sorted by).
	 * @param array   $args    keyvalue (bool), two (bool: a key and value table whose rows stand on two columns where there
	 *                         is room, a page's or an opened row's facts), caption, labelledby, end (bool: the table ends its card although it is not
	 *                         the body's last child, as a table inside the card's one form is; its last row then draws no
	 *                         hairline of its own, as a table that is the body's last child draws none), wide (bool: a
	 *                         table of seven columns or more, which the sheet stacks as on a phone while the dashboard's
	 *                         main area is too narrow for it, under 880px; or 936: such a table that needs about 936px of
	 *                         that area, which stacks under 936px too, Programs running; Task 18d), fixed (bool: a table of a family, design 2.7, whose columns
	 *                         are laid out by the widths its columns give and not by what the cells hold, so the columns
	 *                         of the family's tables start at the same places; task V1, ruling 14). A table that is not a
	 *                         key and value table also says how many pairs a stacked row holds, its row header, its
	 *                         action and a joining cell aside (`wpcpm-ui-table--pairs-N`, at most 9), for the sheet's
	 *                         balanced lines (Task 18f). A column may say `joins` => true: when the table is stacked
	 *                         its cell joins the row's header line, at its end, without its label (a status tag that
	 *                         speaks for itself; the cohort month table's Outlook). Such a table says so
	 *                         (`wpcpm-ui-table--joins`), and the sheet gives the row's name the room beside that cell,
	 *                         so a long name wraps before it and never runs under it.
	 * @return string Escaped markup, up to the opening of the body; table_close() ends it.
	 */
	public static function table_open( array $columns, array $args = array() ): string {
		// How many label and value pairs a stacked row holds, so the sheet can set them in balanced lines: its row header,
		// its action (a line of its own) and a cell that joins the header line aside (Task 18f, fix rounds 2 and 3); a key
		// and value table stacks label over value and says nothing.
		$pairs = 0;
		$joins = false;
		foreach ( $columns as $column ) {
			$pairs += empty( $column['header'] ) && 'action' !== ( $column['kind'] ?? '' ) && empty( $column['joins'] ) ? 1 : 0;
			$joins  = $joins || ! empty( $column['joins'] );
		}
		$pairs = empty( $args['keyvalue'] ) && $pairs > 0 ? ' wpcpm-ui-table--pairs-' . min( 9, $pairs ) : '';
		// A table one of whose columns joins the header's line says so too, so the sheet can keep a stacked row's name clear
		// of that cell (a hundred-letter name ran under the state tag at 375px); a key and value table has no such line.
		$joins = empty( $args['keyvalue'] ) && $joins ? ' wpcpm-ui-table--joins' : '';
		$out   = '<table class="wpcpm-ui-table' . ( ! empty( $args['keyvalue'] ) ? ' wpcpm-ui-table--keyvalue' . ( ! empty( $args['two'] ) ? ' wpcpm-ui-table--two' : '' ) : '' ) . ( ! empty( $args['end'] ) ? ' wpcpm-ui-table--end' : '' ) . ( ! empty( $args['wide'] ) ? ' wpcpm-ui-table--wide' : '' ) . ( 936 === ( $args['wide'] ?? false ) ? ' wpcpm-ui-table--wide-936' : '' ) . ( ! empty( $args['fixed'] ) ? ' wpcpm-ui-table--fixed' : '' ) . $pairs . $joins . '" role="table"';
		if ( isset( $args['labelledby'] ) && '' !== (string) $args['labelledby'] ) {
			$out .= ' aria-labelledby="' . esc_attr( (string) $args['labelledby'] ) . '"';
		}
		$out .= '>';
		if ( isset( $args['caption'] ) && '' !== (string) $args['caption'] ) {
			$out .= '<caption class="screen-reader-text">' . esc_html( (string) $args['caption'] ) . '</caption>';
		}

		$widths = '';
		$any    = false;
		foreach ( $columns as $column ) {
			$width   = preg_replace( '/[^0-9a-z.%]/i', '', (string) ( $column['width'] ?? '' ) );
			$any     = $any || '' !== $width;
			$widths .= '' !== $width ? '<col style="width:' . esc_attr( $width ) . '">' : '<col>';
		}
		if ( $any ) {
			$out .= '<colgroup>' . $widths . '</colgroup>';
		}

		if ( ! empty( $args['keyvalue'] ) ) {
			return $out . '<tbody role="rowgroup">';
		}

		$out .= '<thead role="rowgroup"><tr role="row">';
		foreach ( $columns as $column ) {
			$label = (string) ( $column['label'] ?? '' );
			$sort  = '' !== $label && isset( $column['sort'] ) && is_array( $column['sort'] ) ? self::sort_heading( $label, $column['sort'] ) : array( '', '' );
			$out  .= '<th scope="col" role="columnheader" class="wpcpm-ui-cell--' . esc_attr( (string) ( $column['kind'] ?? 'text' ) ) . '"' . $sort[0] . '>';
			if ( '' !== $sort[1] ) {
				$out .= $sort[1] . '</th>';
				continue;
			}
			$out .= ( '' !== $label ? esc_html( $label ) : '<span class="screen-reader-text">' . esc_html__( 'Action', 'wpcredits-program-manager' ) . '</span>' ) . '</th>';
		}
		return $out . '</tr></thead><tbody role="rowgroup">';
	}

	/**
	 * A column heading that sorts its list: the column's name as a link, and what the list is sorted by said twice,
	 * on the heading cell (`aria-sort`) and by an arrow on the link, never by color alone.
	 *
	 * @param string $label The column's name.
	 * @param array  $sort  href (the address a press goes to; none, or one that is no address, draws the heading as one
	 *                      that does not sort), now ('asc' or 'desc' on the column the list is sorted by, '' on any other).
	 * @return string[] The heading cell's attribute, with its leading space, or ''; and the link, or ''.
	 */
	private static function sort_heading( string $label, array $sort ): array {
		$href = esc_url( (string) ( $sort['href'] ?? '' ) );
		if ( '' === $href ) {
			return array( '', '' );
		}

		$now = (string) ( $sort['now'] ?? '' );
		$now = in_array( $now, array( 'asc', 'desc' ), true ) ? $now : '';
		// A press on the column sorted ascending asks for descending; any other press asks for ascending.
		$name = 'asc' === $now
			/* translators: %s: a column's name, as "Student". The name a screen reader says for the column's heading, which is a link that sorts the list. */
			? __( '%s, sort descending', 'wpcredits-program-manager' )
			/* translators: %s: a column's name, as "Student". The name a screen reader says for the column's heading, which is a link that sorts the list. */
			: __( '%s, sort ascending', 'wpcredits-program-manager' );

		return array(
			'' !== $now ? ' aria-sort="' . ( 'asc' === $now ? 'ascending' : 'descending' ) . '"' : '',
			'<a class="wpcpm-ui-sort' . ( '' !== $now ? ' wpcpm-ui-sort--' . $now : '' ) . '" href="' . $href . '" aria-label="' . esc_attr( sprintf( $name, $label ) ) . '">'
				. '<span class="wpcpm-ui-sort__label">' . esc_html( $label ) . '</span><span class="wpcpm-ui-sort__arrow" aria-hidden="true"></span></a>'
				// Where the table stacks its rows the headings are clipped, for a screen reader alone: the sheet then shows
				// these plain words in place of the link, which would take the keyboard's focus where nobody sees it.
				. '<span class="wpcpm-ui-sort__plain">' . esc_html( $label ) . '</span>',
		);
	}

	/**
	 * The fields that narrow a list, always in view: side by side in one grid across the page's width, the search first
	 * and as wide as two, and at the end one secondary Show that sends the list's form. With no search the fields are as
	 * wide as each other.
	 *
	 * @param array[] $fields The fields, as `field()` takes them, the search first. `chosen()` reads the same ones.
	 * @param string  $more   What the caller adds after them, as `sort_by()`; escaped markup.
	 * @return string Escaped markup; '' with no fields.
	 */
	public static function narrow( array $fields, string $more = '' ): string {
		if ( array() === $fields ) {
			return '';
		}

		$even = 'search' === ( reset( $fields )['type'] ?? '' ) ? '' : ' wpcpm-ui-narrow--even';
		$out  = '<div class="wpcpm-ui-narrow' . $even . '" role="group" aria-label="' . esc_attr( __( 'Narrow the list', 'wpcredits-program-manager' ) ) . '">';
		foreach ( $fields as $field ) {
			$out .= self::field( $field );
		}
		$show = self::button(
			array(
				'label' => __( 'Show', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'type'  => 'submit',
			)
		);

		return $out . $more . '<div class="wpcpm-ui-narrow__send">' . $show . '</div></div>';
	}

	/**
	 * What is chosen, under the fields that narrow: each field that holds a value, by its name and its choice in words,
	 * as a link that takes that one choice off; then Clear all, which takes off all of them.
	 *
	 * @param array[]  $fields  The fields `narrow()` prints. A field's choice reads as its `words`, else as its option's,
	 *                          else as its value.
	 * @param callable $without A field's `key` => the list's address without that choice; not escaped.
	 * @param string   $clear   The list's address with nothing chosen; not escaped.
	 * @return string Escaped markup; '' with nothing chosen.
	 */
	public static function chosen( array $fields, callable $without, string $clear ): string {
		$items = '';
		foreach ( $fields as $field ) {
			$said = self::choice_words( $field );
			if ( '' === $said ) {
				continue;
			}
			/* translators: %s: a choice that narrows a list, as "Country: Poland". The name a screen reader says for the link that takes it off. */
			$name   = sprintf( __( 'Remove %s', 'wpcredits-program-manager' ), $said );
			$items .= '<li><a class="wpcpm-ui-chosen__item" href="' . esc_url( (string) $without( (string) ( $field['key'] ?? '' ) ) ) . '" aria-label="' . esc_attr( $name ) . '">'
				. '<span class="wpcpm-ui-chosen__words">' . esc_html( $said ) . '</span>' . WPCPM_Icons::ui( 'close', 16 ) . '</a></li>';
		}

		return '' === $items ? '' : '<div class="wpcpm-ui-chosen"><ul class="wpcpm-ui-chosen__items" aria-label="' . esc_attr( __( 'What is chosen', 'wpcredits-program-manager' ) ) . '">' . $items . '</ul>'
			. self::clear_link( $clear ) . '</div>';
	}

	/**
	 * What is chosen in one field of a list, in words, as "Country: Poland".
	 *
	 * @param array $field A field, as `narrow()` takes it.
	 * @return string Not escaped; '' for a field that holds no choice.
	 */
	private static function choice_words( array $field ): string {
		$value = (string) ( $field['value'] ?? '' );

		return '' === $value ? '' : sprintf(
			/* translators: 1: a field's name, as "Country", 2: what is chosen in it, as "Poland". */
			__( '%1$s: %2$s', 'wpcredits-program-manager' ),
			(string) ( $field['label'] ?? '' ),
			(string) ( $field['words'] ?? $field['options'][ $value ] ?? $value )
		);
	}

	/**
	 * The line in the place of a list whose search or filters leave no row: that none matches, where it looked, and the
	 * way to a tab that looks wider. With nothing searched for and nothing chosen it is the one sentence alone.
	 *
	 * @param string  $none   The sentence that says that nothing matches, such as "No student matches.".
	 * @param array[] $fields The fields `narrow()` prints, the search among them.
	 * @param string  $tab    The name of the tab the list shows, as "Current"; '' for a list with no tabs.
	 * @param array   $where  `wider()`, or `label` and `href` as `list_empty()` takes them; empty for none.
	 * @return string Escaped markup.
	 */
	public static function none_found( string $none, array $fields, string $tab = '', array $where = array() ): string {
		$find = '';
		$with = array();

		foreach ( $fields as $field ) {
			if ( 'search' === ( $field['type'] ?? '' ) ) {
				$find = trim( (string) ( $field['value'] ?? '' ) );
			} else {
				$with[] = self::choice_words( $field );
			}
		}

		$with = self::joined( $with, ', ' );
		$said = '';

		if ( '' === $find . $with ) {
			return self::list_empty( $none );
		}

		if ( '' !== $find && '' !== $tab && '' !== $with ) {
			/* translators: 1: the words searched for, 2: a tab of the list, as "Current", 3: what else is chosen, as "Country: Poland, Track: Design". */
			$said = sprintf( __( 'Searched for "%1$s" under %2$s, with %3$s.', 'wpcredits-program-manager' ), $find, $tab, $with );
		} elseif ( '' !== $find && '' !== $tab ) {
			/* translators: 1: the words searched for, 2: a tab of the list, as "Current". */
			$said = sprintf( __( 'Searched for "%1$s" under %2$s.', 'wpcredits-program-manager' ), $find, $tab );
		} elseif ( '' !== $find && '' !== $with ) {
			/* translators: 1: the words searched for, 2: what else is chosen, as "Country: Poland, Track: Design". */
			$said = sprintf( __( 'Searched for "%1$s" with %2$s.', 'wpcredits-program-manager' ), $find, $with );
		} elseif ( '' !== $find ) {
			/* translators: %s: the words searched for. */
			$said = sprintf( __( 'Searched for "%s" in the whole list.', 'wpcredits-program-manager' ), $find );
		} elseif ( '' !== $tab && '' !== $with ) {
			/* translators: 1: a tab of the list, as "Current", 2: what else is chosen, as "Country: Poland, Track: Design". */
			$said = sprintf( __( 'Looked under %1$s, with %2$s.', 'wpcredits-program-manager' ), $tab, $with );
		}

		return self::list_empty( self::joined( array( $none, $said, (string) ( $where['words'] ?? '' ) ), ' ' ), $where );
	}

	/**
	 * Words one after another, the empty ones left out.
	 *
	 * @param string[] $words   The words.
	 * @param string   $between What stands between two of them.
	 * @return string Not escaped.
	 */
	private static function joined( array $words, string $between ): string {
		return implode( $between, array_diff( $words, array( '' ) ) );
	}

	/**
	 * What the same search finds under a tab that looks wider, for `none_found()`: a link there that says how many, or
	 * that there is none there either.
	 *
	 * @param int    $count How many rows the same words and filters leave there.
	 * @param string $tab   The tab's name, as "All".
	 * @param string $href  Its address with the same words and filters, not escaped.
	 * @return array `label` and `href`; `words` for none.
	 */
	public static function wider( int $count, string $tab, string $href ): array {
		if ( $count < 1 ) {
			/* translators: %s: a tab of the list, as "All". Said after "Searched for ... under Current." */
			return array( 'words' => sprintf( __( 'None under %s either.', 'wpcredits-program-manager' ), $tab ) );
		}

		return array(
			/* translators: 1: how many rows, 2: the tab of the list they are under, as "All". A link. */
			'label' => sprintf( __( 'Show %1$s under %2$s', 'wpcredits-program-manager' ), number_format_i18n( $count ), $tab ),
			'href'  => $href,
		);
	}

	/**
	 * The line over a list: how many rows it holds, and at its end what can be done with all of them.
	 *
	 * @param string $count The rows, in words, as "34 enrollments".
	 * @param string $end   What stands at the line's end, as the form that sends the list as a file; escaped markup.
	 * @param string $note  Words beside the count that say what the rows have in common, or ''.
	 * @param string $link  A link before $end, as button() makes it, or '': the two keep together, on a line of their own
	 *                      where there is no room beside the count.
	 * @return string Escaped markup.
	 */
	public static function list_head( string $count, string $end = '', string $note = '', string $link = '' ): string {
		$end = '' === $link ? $end : '<div class="wpcpm-ui-list-head__end">' . $link . $end . '</div>';

		return '<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">' . esc_html( $count ) . '</p>'
			. ( '' === $note ? '' : '<p class="wpcpm-ui-list-head__note">' . esc_html( $note ) . '</p>' ) . $end . '</div>';
	}

	/**
	 * The button that sends a list as a CSV file. Where the list has more pages than one it says that the file holds
	 * them all, which the page's rows would leave in doubt.
	 *
	 * @param int $total How many rows the list holds.
	 * @param int $pages How many pages it is on.
	 * @return string Escaped markup.
	 */
	public static function file_button( int $total = 0, int $pages = 1 ): string {
		return self::button(
			array(
				/* translators: %s: how many rows the list holds, on all its pages. */
				'label' => $pages > 1 ? sprintf( __( 'Download all %s as CSV', 'wpcredits-program-manager' ), number_format_i18n( $total ) ) : __( 'Download as CSV', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
				'type'  => 'submit',
			)
		);
	}

	/**
	 * Whose rows a list shows, at the head's end: the words, and one quiet link that shows the others. No Save: the link
	 * is the switch.
	 *
	 * @param string $label What is shown, as "Showing your schools".
	 * @param string $link  The link's words, as "Show all schools".
	 * @param string $href  Its address, not escaped.
	 * @return string Escaped markup.
	 */
	public static function viewing_switch( string $label, string $link, string $href ): string {
		return '<div class="wpcpm-ui-viewing"><span class="' . self::VIEWING_LABEL . '">' . esc_html( $label ) . '</span>' . self::button(
			array(
				'label' => $link,
				'kind'  => 'quiet',
				'href'  => $href,
				'side'  => 'front',
			)
		) . '</div>';
	}

	/**
	 * Sort by, as one select: what sorts a list where its table stacks its rows and draws no headings. Each choice is a
	 * column and its way, in words that fit the column. The sheet shows it only at those widths. At every width it is a
	 * field of the list's form, so a search keeps the sort. `WPCPM_List_State::read()` reads its value.
	 *
	 * @param array $args id, name (the list's sort argument), options (a sort's key to its column's name and what it
	 *                    holds: 'text', 'date', 'number' or 'ready'), value (the sort the list has), dir ('asc' or 'desc'), wide
	 *                    (what the list's table is given in `table_open()`: a wide table stacks sooner).
	 * @return string Escaped markup; '' with no options.
	 */
	public static function sort_by( array $args ): string {
		$field = self::sort_field( $args );

		return '' === $field ? '' : '<div class="' . self::sort_by_class( $args['wide'] ?? false ) . '">' . $field . '</div>';
	}

	/**
	 * Sort by as the field alone, for a list whose rows are never under headings: in view at every width, in its row of
	 * fields.
	 *
	 * @param array $args `sort_by()`'s.
	 * @return string Escaped markup; '' with no options.
	 */
	public static function sort_field( array $args ): string {
		$options = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
		if ( array() === $options ) {
			return '';
		}

		$ways = array(
			/* translators: %s: a column's name. */
			'text'   => array( __( '%s, A to Z', 'wpcredits-program-manager' ), __( '%s, Z to A', 'wpcredits-program-manager' ) ),
			/* translators: %s: the name of a column of dates. */
			'date'   => array( __( '%s, oldest first', 'wpcredits-program-manager' ), __( '%s, newest first', 'wpcredits-program-manager' ) ),
			/* translators: %s: the name of a column of numbers. */
			'number' => array( __( '%s, fewest first', 'wpcredits-program-manager' ), __( '%s, most first', 'wpcredits-program-manager' ) ),
			/* translators: %s: the name of a column that says whether a row is ready, or what it still lacks. */
			'ready'  => array( __( '%s, can be created first', 'wpcredits-program-manager' ), __( '%s, can be created last', 'wpcredits-program-manager' ) ),
		);

		$choices = array();

		foreach ( $options as $key => $column ) {
			list( $name, $holds ) = $column;

			$choices[ $key . '-asc' ]  = sprintf( $ways[ $holds ][0], $name );
			$choices[ $key . '-desc' ] = sprintf( $ways[ $holds ][1], $name );
		}

		return self::field(
			array(
				'id'      => (string) ( $args['id'] ?? '' ),
				'name'    => (string) ( $args['name'] ?? '' ),
				'label'   => __( 'Sort by', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $choices,
				'value'   => (string) ( $args['value'] ?? '' ) . ( 'desc' === ( $args['dir'] ?? '' ) ? '-desc' : '-asc' ),
			)
		);
	}

	/**
	 * What travels with a form sent by GET, as hidden fields. Such a form drops its address's query, so what the query
	 * holds goes with it: the page itself, on a site with plain addresses (`?page_id=42`).
	 *
	 * @param string $address The form's address; not escaped.
	 * @param array  $args    What else to send, an argument => its value; it wins over the address's own.
	 * @return string Escaped markup.
	 */
	public static function hidden_fields( string $address, array $args ): string {
		$held = array();

		if ( false !== strpos( $address, '?' ) ) {
			wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $held );
		}

		$out = '';

		foreach ( array_merge( array_filter( $held, 'is_scalar' ), $args ) as $name => $value ) {
			$out .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
		}

		return $out;
	}

	/**
	 * Sort by for a list with no form of its own: a form that holds it and its Show, which the sheet shows and hides as
	 * one, at the widths `sort_by()` is shown at.
	 *
	 * @param array  $args   `sort_by()`'s.
	 * @param array  $hidden What the list's address holds besides its sort, an argument => its value.
	 * @param string $action The list's address without arguments, with its anchor; not escaped.
	 * @return string Escaped markup; '' with no options.
	 */
	public static function sort_alone( array $args, array $hidden, string $action ): string {
		$sort_by = self::sort_by( $args );

		if ( '' === $sort_by ) {
			return '';
		}

		$out  = '<form method="get" action="' . esc_url( $action ) . '" class="' . self::sort_by_class( $args['wide'] ?? false ) . '">';
		$out .= self::hidden_fields( $action, $hidden );

		$show = self::button(
			array(
				'label' => __( 'Show', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'type'  => 'submit',
			)
		);

		return $out . '<div class="wpcpm-ui-narrow">' . $sort_by . '<div class="wpcpm-ui-narrow__send">' . $show . '</div></div></form>';
	}

	/**
	 * Sort by's classes: how wide its table is, in the table's own words, so the sheet shows it where that table stacks.
	 *
	 * @param bool|int $wide `table_open()`'s wide.
	 * @return string
	 */
	private static function sort_by_class( $wide ): string {
		return 'wpcpm-ui-sort-by' . ( $wide ? ' wpcpm-ui-sort-by--wide' : '' ) . ( 936 === $wide ? ' wpcpm-ui-sort-by--wide-936' : '' );
	}

	/**
	 * The paging line under a list of records: the rows shown and the total, the steps to the first, the previous, the
	 * next and the last page, and the rows per page.
	 *
	 * @param array $args label (the navigation's name, as "Students, pages"), from, to, total, page, pages, hrefs (first,
	 *                    prev, next, last: an address, or '' where there is no page to go to, which prints the word as
	 *                    one that is off), sizes (each: size, href, current).
	 * @return string Escaped markup; '' for no rows. One page prints no steps. A list no longer than the smallest size
	 *                prints no sizes: there is nothing to choose.
	 */
	public static function paging( array $args ): string {
		$total = (int) ( $args['total'] ?? 0 );
		if ( $total <= 0 ) {
			return '';
		}

		$pages = max( 1, (int) ( $args['pages'] ?? 1 ) );
		$page  = min( $pages, max( 1, (int) ( $args['page'] ?? 1 ) ) );
		$out   = '<nav class="wpcpm-ui-paging" aria-label="' . esc_attr( (string) ( $args['label'] ?? '' ) ) . '">';
		$out  .= '<p class="wpcpm-ui-paging__line">' . esc_html(
			sprintf(
				/* translators: 1: the number of the first row shown, 2: the number of the last row shown, 3: how many rows the list holds. As "51 to 100 of 1,234". */
				__( '%1$s to %2$s of %3$s', 'wpcredits-program-manager' ),
				number_format_i18n( (int) ( $args['from'] ?? 0 ) ),
				number_format_i18n( (int) ( $args['to'] ?? 0 ) ),
				number_format_i18n( $total )
			)
		) . '</p>';

		if ( $pages > 1 ) {
			$hrefs = isset( $args['hrefs'] ) && is_array( $args['hrefs'] ) ? $args['hrefs'] : array();
			$step  = static function ( string $key, string $words ) use ( $hrefs ): string {
				$href = esc_url( (string) ( $hrefs[ $key ] ?? '' ) );

				return '' !== $href
					? '<a class="wpcpm-ui-paging__step" href="' . $href . '">' . esc_html( $words ) . '</a>'
					: '<span class="wpcpm-ui-paging__step wpcpm-ui-paging__step--off" aria-disabled="true">' . esc_html( $words ) . '</span>';
			};

			$out .= '<div class="wpcpm-ui-paging__steps">'
				. $step( 'first', __( 'First', 'wpcredits-program-manager' ) )
				. $step( 'prev', __( 'Previous', 'wpcredits-program-manager' ) )
				. '<span class="wpcpm-ui-paging__now">' . esc_html(
					sprintf(
						/* translators: 1: the number of the page shown, 2: how many pages the list has. As "Page 2 of 25". */
						__( 'Page %1$s of %2$s', 'wpcredits-program-manager' ),
						number_format_i18n( $page ),
						number_format_i18n( $pages )
					)
				) . '</span>'
				. $step( 'next', __( 'Next', 'wpcredits-program-manager' ) )
				. $step( 'last', __( 'Last', 'wpcredits-program-manager' ) )
				. '</div>';
		}

		$sizes = array();
		foreach ( isset( $args['sizes'] ) && is_array( $args['sizes'] ) ? $args['sizes'] : array() as $size ) {
			$href = is_array( $size ) ? esc_url( (string) ( $size['href'] ?? '' ) ) : '';
			if ( '' !== $href && (int) ( $size['size'] ?? 0 ) > 0 ) {
				$sizes[] = array( (int) $size['size'], $href, ! empty( $size['current'] ) );
			}
		}

		if ( array() !== $sizes && $total > min( array_column( $sizes, 0 ) ) ) {
			$words = __( 'Rows per page', 'wpcredits-program-manager' );
			$out  .= '<div class="wpcpm-ui-paging__sizes" role="group" aria-label="' . esc_attr( $words ) . '"><span class="wpcpm-ui-paging__label">' . esc_html( $words ) . '</span>';
			foreach ( $sizes as $size ) {
				$out .= '<a class="wpcpm-ui-paging__size' . ( $size[2] ? ' wpcpm-ui-paging__size--current' : '' ) . '" href="' . $size[1] . '"' . ( $size[2] ? ' aria-current="true"' : '' ) . '>' . esc_html( number_format_i18n( $size[0] ) ) . '</a>';
			}
			$out .= '</div>';
		}

		return $out . '</nav>';
	}

	/**
	 * The link that takes every filter, the search and the sort off a list: the quiet button, as a link.
	 *
	 * @param string $href The list's address with nothing chosen; '' prints nothing.
	 * @return string Escaped markup.
	 */
	public static function clear_link( string $href ): string {
		return '' === $href ? '' : self::button(
			array(
				'label' => __( 'Clear all', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
				'href'  => $href,
			)
		);
	}

	/**
	 * One table cell (design 2.7), with its column's name for the phone layout.
	 *
	 * @param array  $column A column as given to table_open(); `header` => true prints a row header (`th`)
	 *                       for the label cell of a key and value table, with the header's look; `header` => 'row'
	 *                       prints a wide table's row header, the cell that names its row (a sponsor, a student, a
	 *                       month), with the class `wpcpm-ui-cell--rowhead`, which reads as a body cell.
	 * @param string $html   The cell's content, already escaped.
	 * @param string $kind   '' or 'empty' (an empty value kept in words).
	 * @return string Escaped markup. A body cell holding nothing, or white space alone, is marked blank
	 *                (`wpcpm-ui-cell--blank`), so a stacked table draws neither it nor its column's name (Task 18e).
	 */
	public static function cell( array $column, string $html, string $kind = '' ): string {
		$label  = (string) ( $column['label'] ?? '' );
		$header = $column['header'] ?? false;
		$class  = 'wpcpm-ui-cell--' . esc_attr( (string) ( $column['kind'] ?? 'text' ) ) . ( 'row' === $header ? ' wpcpm-ui-cell--rowhead' : '' ) . ( 'empty' === $kind ? ' wpcpm-ui-cell--empty' : '' ) . ( ! empty( $column['joins'] ) ? ' wpcpm-ui-cell--joins' : '' );
		if ( ! empty( $header ) ) {
			return '<th scope="row" role="rowheader" class="' . $class . '">' . $html . '</th>';
		}
		if ( '' === trim( $html ) ) {
			$class .= ' wpcpm-ui-cell--blank';
		}
		return '<td class="' . $class . '" role="cell"' . ( '' !== $label ? ' data-label="' . esc_attr( $label ) . '"' : '' ) . '>' . $html . '</td>';
	}

	/**
	 * A cell's second line (design 2.7): words under the cell's value, on a line of their own, muted, wrapping even in
	 * a number cell. Put it in the cell's html after the value. One ordinary space comes before it, so a screen reader
	 * hears the value and the line apart; the line is a block, so the space moves nothing on screen.
	 *
	 * @param string $text The words.
	 * @param string $html The line as markup the caller already escaped (a name with its link and its mark), printed as
	 *                     given in place of the text, as `intro()` takes one; '' for none, and the text is printed as
	 *                     before (1.123.93).
	 * @param bool   $one  Whether the line stays one line on a computer, however long: what does not fit ends in an
	 *                     ellipsis, and the whole text is the line's title. For an address, which is also where the name
	 *                     leads.
	 * @return string Escaped markup.
	 */
	public static function cell_sub( string $text, string $html = '', bool $one = false ): string {
		return ' <span class="wpcpm-ui-cell__sub' . ( $one ? ' wpcpm-ui-cell__sub--one" title="' . esc_attr( $text ) : '' ) . '">' . ( '' !== $html ? $html : esc_html( $text ) ) . '</span>';
	}

	/**
	 * A person's email address as a link to the reader's own mail: the account's, else the one kept with the record; and
	 * the one kept as well, in a sentence, when it is another (1.123.141).
	 *
	 * @param string $account The account's address; '' for a person with none.
	 * @param string $kept    The address kept with the record.
	 * @param string $another The sentence, with `%s` where the one kept goes; not escaped.
	 * @return string Escaped markup; '' when neither is an address.
	 */
	public static function mail_line( string $account, string $kept, string $another ): string {
		$kept    = strtolower( trim( $kept ) );
		$address = strtolower( trim( $account ) );
		$address = is_email( $address ) ? $address : $kept;

		if ( ! is_email( $address ) ) {
			return '';
		}

		// The name before the @ is encoded: a question mark there would otherwise end the address in the link.
		$at   = (int) strrpos( $address, '@' );
		$link = 'mailto:' . rawurlencode( substr( $address, 0, $at ) ) . substr( $address, $at );
		$line = '<a href="' . esc_url( $link ) . '">' . esc_html( $address ) . '</a>';

		return $kept === $address || ! is_email( $kept ) ? $line : $line . '. ' . esc_html( sprintf( $another, $kept ) );
	}

	/**
	 * An email address, escaped, with a break opportunity (`<wbr>`) after the @ and after each dot: in a narrow column it
	 * goes on to the next line between two of its parts, never in the middle of one.
	 *
	 * @param string $address The address, escaped here.
	 * @return string Escaped markup.
	 */
	public static function address( string $address ): string {
		return implode( '<wbr>', array_map( 'esc_html', (array) preg_split( '/(?<=[@.])(?=[^@.])/', $address ) ) );
	}

	/**
	 * Words a person typed, escaped, with a break opportunity (`<wbr>`) after every 10 characters inside any run of 21
	 * characters or more that holds no white space and no hyphen (1.123.93): a long unbroken run in a name may then
	 * break, at those points only, rather than widen its table past the card, and every shorter word keeps its line as
	 * it did. Characters are counted as a reader sees them (grapheme clusters), so a letter and its combining marks are
	 * never parted, and an entity the text already holds (`&amp;`) counts as one. Text with no such run is exactly what
	 * `esc_html()` gives. Put it in a cell's html, inside a link too.
	 *
	 * @param string $text The words, escaped here.
	 * @return string Escaped markup.
	 */
	public static function breakable( string $text ): string {
		$unit  = '(?:&(?:#[0-9]+|#x[0-9a-fA-F]+|[A-Za-z][A-Za-z0-9]*);|(?![\s\-])\X)';
		$parts = preg_split( '/(' . $unit . '{21,})/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $parts ) || 1 === count( $parts ) ) {
			return esc_html( $text );
		}

		$out = '';

		foreach ( $parts as $n => $part ) {
			if ( 0 === $n % 2 ) {
				$out .= esc_html( $part );
				continue;
			}

			preg_match_all( '/' . $unit . '/u', $part, $units );
			$out .= implode(
				'<wbr>',
				array_map(
					static function ( array $chunk ): string {
						return esc_html( implode( '', $chunk ) );
					},
					array_chunk( $units[0], 10 )
				)
			);
		}

		return $out;
	}

	/**
	 * A run of words that never breaks inside itself (Task 18d): a date in a range that may break between its dates, at
	 * the range's own words. Put it in a cell's html.
	 *
	 * @param string $text The words.
	 * @return string Escaped markup.
	 */
	public static function whole( string $text ): string {
		return '<span class="wpcpm-ui-whole">' . esc_html( $text ) . '</span>';
	}

	/**
	 * A sentence, escaped, with each of the plugin's commands in it (`wp wpcredits`, a command name, then any options)
	 * in `<code class="wpcpm-ui-command">`. WordPress's wptexturize runs over a page after its blocks and turns a double
	 * hyphen into a dash, so `--remove=<key>` printed as plain text would show a dash and fail when pasted; inside
	 * `<code>` it is left alone. A full stop or comma after a command stays outside it. The part's rule lets the command
	 * wrap at its spaces, so a long one never widens its cell. Put it in a cell's html.
	 *
	 * @param string $text The sentence, escaped here.
	 * @return string Escaped markup.
	 */
	public static function with_commands( string $text ): string {
		return (string) preg_replace_callback(
			'/\bwp wpcredits [a-z_]+(?: --?[a-z][a-z_-]*(?:=\S+?)?)*(?=[.,]?(?:\s|$))/',
			static function ( array $m ): string {
				return '<code class="wpcpm-ui-command">' . $m[0] . '</code>';
			},
			esc_html( $text )
		);
	}

	/**
	 * Open a table row, with the role that keeps it a row when the phone layout sets display: block.
	 *
	 * @param array $args id, class, data (all optional; data as button() takes it, for a script that works on the row).
	 * @return string Escaped markup; row_close() ends it.
	 */
	public static function row_open( array $args = array() ): string {
		$id    = (string) ( $args['id'] ?? '' );
		$class = (string) ( $args['class'] ?? '' );
		return '<tr role="row"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . self::data_attrs( $args['data'] ?? array() ) . '>';
	}

	/**
	 * Close a table row.
	 *
	 * @return string Markup.
	 */
	public static function row_close(): string {
		return '</tr>';
	}

	/**
	 * Close a table.
	 *
	 * @return string Markup.
	 */
	public static function table_close(): string {
		return '</tbody></table>';
	}

	/**
	 * Open a list of rows (design 2.8).
	 *
	 * @param array $args facts ('under': the design's people rows, for a list whose rows carry no tag: each row's name on
	 *                    line 1, its facts on line 2 under it in the muted ink, the action at the row's end across both
	 *                    lines, the note under as ever; prints the list's modifier `wpcpm-ui-list--under`; anything else,
	 *                    or none, keeps the four columns and prints the list as before; Task 18c), titles ('names': a list
	 *                    in four columns whose rows are people, schools or companies. On a phone its tags go under a name
	 *                    they would break, as they do in a list with its facts under (`wpcpm-ui-list--names`; 1.123.145);
	 *                    without it the tags stay in one column at the row's end, which suits titles that are sentences).
	 * @return string Markup.
	 */
	public static function list_open( array $args = array() ): string {
		return '<ul class="wpcpm-ui-list' . ( 'under' === ( $args['facts'] ?? '' ) ? ' wpcpm-ui-list--under' : '' ) . ( 'names' === ( $args['titles'] ?? '' ) ? ' wpcpm-ui-list--names' : '' ) . '">';
	}

	/**
	 * Close a list of rows.
	 *
	 * @return string Markup.
	 */
	public static function list_close(): string {
		return '</ul>';
	}

	/**
	 * The one muted line a list shows when a filter or a search leaves no row (design 2.8).
	 *
	 * It prints a paragraph, not a list item, so a caller prints it outside the list: after list_close(), or in
	 * place of the list.
	 *
	 * @param string $text  The words.
	 * @param array  $where `label` and `href` of the place where the rows are, when the choices leave them out here
	 *                      (1.123.143); empty for none.
	 * @return string Escaped markup.
	 */
	public static function list_empty( string $text, array $where = array() ): string {
		$link = isset( $where['label'], $where['href'] ) ? ' <a href="' . esc_url( $where['href'] ) . '">' . esc_html( $where['label'] ) . '</a>' : '';

		return '<p class="wpcpm-ui-list__empty">' . esc_html( $text ) . $link . '</p>';
	}

	/**
	 * One list row (design 2.8): the name, the state, the facts and the action, and the row's form under it.
	 *
	 * @param array $args name, href (the name as a link, as item_header()'s), mark (already escaped, after the
	 *                    name), tag (words, tone), facts (as item_header()), actions (button() markup, or a form
	 *                    holding one: the cell is a div; a row with none prints no cell, so on a phone no empty cell
	 *                    takes a line of the grid), note (plain text on a line of its own under the row's line, '' for
	 *                    none), form (markup), form_id, media (markup built and escaped by the caller, as a fact's
	 *                    `html` is: an image or initials, drawn in a 40px box at the row's start, before the name;
	 *                    '' for none, and the row prints as it did without it). A list passes media for every row or
	 *                    for none, so its names line up; level (h4 or h5: the name printed inside that heading,
	 *                    with the same look, so a screen reader moves from row to row by heading; anything else, or
	 *                    none, keeps the name a span, as it was); id (the row's own id, an anchor a link lands on; ''
	 *                    or none prints none, as before); name_html (the name as markup the caller escaped, printed
	 *                    as given in place of name, inside the link when there is an href: a long name through
	 *                    breakable(); '' or none prints the name as before, Institution Dashboard Task 15); more (markup
	 *                    the caller built from the parts and escaped, as `form` is, printed under the note and over the
	 *                    form, at the row's full width, the row marked `wpcpm-ui-list__row--more` (on a phone it reads
	 *                    before the row's action, as a note does): an event's description, a note() or a folded one,
	 *                    Institution Dashboard Task 22; '' or none prints the row as before), pick (a pick(), the box
	 *                    that selects the row, at its start; a list gives one to every row or to none).
	 * @return string Escaped markup, given the caller escaped the markup it passed.
	 */
	public static function row( array $args ): string {
		$form  = (string) ( $args['form'] ?? '' );
		$more  = (string) ( $args['more'] ?? '' );
		$note  = (string) ( $args['note'] ?? '' );
		$media = (string) ( $args['media'] ?? '' );
		$pick  = (string) ( $args['pick'] ?? '' );
		$name  = '' !== (string) ( $args['name_html'] ?? '' ) ? (string) $args['name_html'] : esc_html( (string) ( $args['name'] ?? '' ) );
		$href  = (string) ( $args['href'] ?? '' );
		$tag   = isset( $args['level'] ) && in_array( $args['level'], array( 'h4', 'h5' ), true ) ? (string) $args['level'] : 'span';
		$act   = implode( '', ( isset( $args['actions'] ) && is_array( $args['actions'] ) ? $args['actions'] : array() ) );
		$id    = (string) ( $args['id'] ?? '' );
		$out   = '<li class="wpcpm-ui-list__row' . ( '' !== $note ? ' wpcpm-ui-list__row--note' : '' ) . ( '' !== $more ? ' wpcpm-ui-list__row--more' : '' ) . ( '' !== $media ? ' wpcpm-ui-list__row--media' : '' ) . ( '' !== $pick ? ' wpcpm-ui-list__row--pick' : '' ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>'
			. $pick
			. ( '' !== $media ? '<span class="wpcpm-ui-list__media">' . $media . '</span>' : '' )
			. '<div class="wpcpm-ui-list__line"><' . $tag . ' class="wpcpm-ui-list__name">'
			. ( '' !== $href ? '<a href="' . esc_url( $href ) . '">' . $name . '</a>' : $name ) . (string) ( $args['mark'] ?? '' ) . '</' . $tag . '>'
			. self::tag_from( $args['tag'] ?? null )
			. '<span class="wpcpm-ui-list__facts">' . self::facts_html( $args['facts'] ?? array() ) . '</span>'
			. ( '' !== $act ? '<div class="wpcpm-ui-list__act">' . $act . '</div>' : '' ) . '</div>';
		if ( '' !== $note ) {
			$out .= '<p class="wpcpm-ui-list__note">' . esc_html( $note ) . '</p>';
		}
		if ( '' !== $more ) {
			$out .= '<div class="wpcpm-ui-list__more">' . $more . '</div>';
		}
		if ( '' !== $form ) {
			$out .= '<div class="wpcpm-ui-list__form" id="' . esc_attr( (string) ( $args['form_id'] ?? '' ) ) . '">' . $form . '</div>';
		}
		return $out . '</li>';
	}

	/**
	 * The box that selects one row of a list, for the form of the bar over it (pick_bar()), which the box names, so the
	 * list needs no form around it. Its label is the whole start of the row, a target of the row's height.
	 *
	 * @param array $args form (the bar's form, its id), name (the field, posted as a list), value, label (what a screen
	 *                    reader says, as "Select Example University"), on (ticked), off (true for a row that cannot be
	 *                    selected: the box is drawn, so the names line up, and takes no press), can (for a bar with
	 *                    several acts, the values of those the row can be selected for).
	 * @return string Escaped markup.
	 */
	public static function pick( array $args ): string {
		return '<label class="wpcpm-ui-pick"><input type="checkbox" class="wpcpm-ui-pick__box" form="' . esc_attr( (string) ( $args['form'] ?? '' ) ) . '" name="' . esc_attr( (string) ( $args['name'] ?? '' ) ) . '[]" value="' . esc_attr( (string) ( $args['value'] ?? '' ) ) . '"'
			. ( ! empty( $args['off'] ) ? ' disabled' : ( ! empty( $args['on'] ) ? ' checked' : '' ) ) . ( ! empty( $args['can'] ) ? ' data-wpcpm-can="' . esc_attr( implode( ' ', (array) $args['can'] ) ) . '"' : '' ) . '><span class="screen-reader-text">' . esc_html( (string) ( $args['label'] ?? '' ) ) . '</span></label>';
	}

	/**
	 * The cell that names a table's row, with the box that selects the row at its start. The box stands on the name's
	 * first line, so what the cell holds under the name stays under the name.
	 *
	 * @param string $box  Escaped markup: `pick()`.
	 * @param string $html Escaped markup: the cell without the box.
	 * @return string Escaped markup.
	 */
	public static function pick_cell( string $box, string $html ): string {
		return '<div class="wpcpm-ui-pick-cell">' . $box . '<div class="wpcpm-ui-pick-cell__name">' . $html . '</div></div>';
	}

	/**
	 * What a press did, and the button that takes it back, 12px under it.
	 *
	 * @param string $message Escaped markup: the message.
	 * @param string $action  Escaped markup: the form with the button.
	 * @return string Escaped markup.
	 */
	public static function outcome( string $message, string $action ): string {
		return '<div class="wpcpm-ui-outcome">' . $message . $action . '</div>';
	}

	/**
	 * Open the block that holds a pick_bar() and the list it is for: the bar stays in view as far as the block reaches.
	 *
	 * @return string Markup; picks_close() ends it.
	 */
	public static function picks_open(): string {
		return '<div class="wpcpm-ui-picks">';
	}

	/**
	 * Close picks_open().
	 *
	 * @return string Markup.
	 */
	public static function picks_close(): string {
		return '</div>';
	}

	/**
	 * The bar over a list whose rows are selected for one change: what it is for and what to do next, all of them at a
	 * press, none of them; the change's fields; and the one press, which leads to a page to read before anything is saved.
	 * With none selected it says what it does and to select rows first; with some, how many, and to choose the change.
	 * `parts.js` counts the boxes, changes the words and ticks the boxes in place; without it both links open the list
	 * again. How many are selected stands beside the one press too, where the fields part it from the bar's first line; the
	 * script writes it there, and a screen reader, which hears that line change, is not told twice. A list that keeps its
	 * rows in folds gives each fold's head `picks` (`fold_head()`), so a closed one says how many of its rows are selected.
	 *
	 * @param array $args id (the form's, which each row's pick() names), action, hidden (escaped markup: the action, the
	 *                    nonce, the list's choices), label (what the bar is for, its words with none selected), hint (what
	 *                    to do first), next (what to do once some are selected), on (how many are
	 *                    selected as drawn), total (how many the list holds), most (the most one change takes), all and
	 *                    none (the addresses of the list with all selected and with none), all_label ('' draws
	 *                    no such link: no row of the page can be selected), every (the address of the list with the rows
	 *                    of all its pages selected, '' for no such link), every_label, rest (how many are selected on
	 *                    other pages, 0 for none; with some, each link is followed and ticks nothing in place), rest_can
	 *                    (what those can take, for acts), fields (as field() takes them; one whose `data` has
	 *                    `wpcpm-carry` keeps its value when a link opens the list again, in the argument it names; a list
	 *                    with pages gives most of these by `WPCPM_List_State::pick_links()`), button, button_on and button_one (the button's words with
	 *                    several rows selected, `%s` for how many, and with one; left out, the button says the same with
	 *                    any number), once (what the button says while a press is on its way: the form is then posted
	 *                    once, forms.js; for a bar whose list draws no closed box, since a way back in the browser opens
	 *                    every control of such a form), message (a refusal, escaped markup, '' for none); or, for a
	 *                    bar with several acts, no fields and no button but acts_name (the buttons' name) and acts
	 *                    (groups, each a label and its buttons: value, label, kind), every one drawn from the start and
	 *                    working once a selected row's `can` holds it.
	 * @return string Escaped markup.
	 */
	public static function pick_bar( array $args ): string {
		$rest  = (int) ( $args['rest'] ?? 0 );
		$on    = (int) ( $args['on'] ?? 0 ) + $rest;
		$total = (int) ( $args['total'] ?? 0 );
		$every = (string) ( $args['every'] ?? '' );
		$whole = (string) ( $args['all_label'] ?? '' );
		$words = self::picked_words( $rest );
		$press = (string) ( $args['button'] ?? '' );
		$some  = (string) ( $args['button_on'] ?? '' );
		$one   = (string) ( $args['button_one'] ?? $some );
		$say   = 1 === $on ? $one : $some;

		$button = empty( $args['acts'] ) ? self::button(
			array(
				'label'   => '' !== $some && $on > 0 ? sprintf( $say, number_format_i18n( $on ) ) : $press,
				'type'    => 'submit',
				'confirm' => (string) ( $args['confirm'] ?? '' ),
				'data'    => '' === $some ? array() : array(
					'wpcpm-picked'     => $some,
					'wpcpm-picked-one' => $one,
					'wpcpm-unpicked'   => $press,
				),
			)
		) : '';
		$fields = '';
		$label  = (string) ( $args['label'] ?? '' );
		$hint   = (string) ( $args['hint'] ?? '' );
		$next   = (string) ( $args['next'] ?? '' );
		$once   = (string) ( $args['once'] ?? '' );

		if ( $rest > 0 ) {
			// Nothing else at the bar says that a box still works while most of the rows selected are out of sight.
			$next = __( 'To leave one out, clear the box; the others stay selected.', 'wpcredits-program-manager' ) . ' ' . $next;
		}

		self::enqueue_script();

		foreach ( (array) ( $args['fields'] ?? array() ) as $field ) {
			$fields .= self::field( $field );
		}

		$out = '<form method="post" action="' . esc_url( (string) ( $args['action'] ?? '' ) ) . '" id="' . esc_attr( (string) ( $args['id'] ?? '' ) ) . '" class="wpcpm-ui-pick-bar' . ( $on > 0 ? ' wpcpm-ui-pick-bar--on' : '' ) . '" aria-label="' . esc_attr( $label ) . '"'
			. ' data-wpcpm-picks="' . esc_attr( (string) $total ) . '" data-wpcpm-picks-most="' . esc_attr( (string) (int) ( $args['most'] ?? $total ) ) . '"'
			. ( $rest > 0 ? ' data-wpcpm-rest="' . esc_attr( (string) $rest ) . '" data-wpcpm-rest-can="' . esc_attr( implode( ' ', (array) ( $args['rest_can'] ?? array() ) ) ) . '"' : '' )
			. ( '' !== $once ? ' data-wpcpm-once data-wpcpm-busy="' . esc_attr( $once ) . '"' : '' ) . '>' . (string) ( $args['hidden'] ?? '' );

		if ( '' !== (string) ( $args['message'] ?? '' ) ) {
			$out .= '<div class="wpcpm-ui-pick-bar__message">' . $args['message'] . '</div>';
		}

		return $out . self::pick_opener( $label, (array) ( $args['acts'] ?? array() ), '' !== (string) ( $args['message'] ?? '' ) ) . '<div class="wpcpm-ui-pick-bar__count"><div class="wpcpm-ui-pick-bar__say" role="status">'
			. '<p class="wpcpm-ui-pick-bar__words" data-wpcpm-picked="' . esc_attr( $words ) . '" data-wpcpm-unpicked="' . esc_attr( $label ) . '">' . esc_html( $on > 0 ? sprintf( $words, number_format_i18n( $on ) ) : $label ) . '</p>'
			. '<p class="wpcpm-ui-pick-bar__hint" data-wpcpm-picked="' . esc_attr( $next ) . '" data-wpcpm-unpicked="' . esc_attr( $hint ) . '">' . esc_html( $on > 0 ? $next : $hint ) . '</p></div>'
			. '<a class="wpcpm-ui-pick-bar__link" href="' . esc_url( (string) ( $args['all'] ?? '' ) ) . '" data-wpcpm-pick-all' . ( '' !== $whole ? '' : ' hidden' ) . '>' . esc_html( $whole ) . '</a>'
			. ( '' !== $every ? '<a class="wpcpm-ui-pick-bar__link" href="' . esc_url( $every ) . '">' . esc_html( (string) ( $args['every_label'] ?? '' ) ) . '</a>' : '' )
			. '<a class="wpcpm-ui-pick-bar__link" href="' . esc_url( (string) ( $args['none'] ?? '' ) ) . '" data-wpcpm-pick-none' . ( $on > 0 ? '' : ' hidden' ) . '>' . esc_html__( 'Clear selection', 'wpcredits-program-manager' ) . '</a></div>'
			. ( '' !== $button ? '<div class="wpcpm-ui-pick-bar__fields">' . $fields . '<div class="wpcpm-ui-pick-bar__send">' . $button . '<p class="wpcpm-ui-pick-bar__beside" data-wpcpm-picked="' . esc_attr( self::picked_words( 0 ) ) . '" aria-hidden="true"></p></div></div>' : self::pick_acts( (string) ( $args['acts_name'] ?? '' ), (array) $args['acts'] ) ) . '</form>';
	}

	/**
	 * The bar as one line, for a window under 800px (short pages, 1.123.143): what the bar is for and the names of its
	 * acts. It is a fold with nothing in it: the sheet shows what follows it once it is open, or once a row is selected,
	 * so it works with no script, and draws no such line from 800px, where the acts are in view.
	 *
	 * @param string  $label What the bar is for.
	 * @param array[] $acts  `pick_bar()`'s; none for a bar with one press, whose label says what that does.
	 * @param bool    $open  Whether the bar has something to say about a press.
	 * @return string Escaped markup.
	 */
	private static function pick_opener( string $label, array $acts, bool $open ): string {
		$names = array();

		foreach ( $acts as $group ) {
			$names = array_merge( $names, array_column( (array) $group['buttons'], 'label' ) );
		}

		return '<details class="wpcpm-ui-pick-bar__fold"' . ( $open ? ' open' : '' ) . '><summary class="wpcpm-ui-pick-bar__opener"><span class="wpcpm-ui-pick-bar__title">' . esc_html( $label ) . '</span>'
			. ( array() === $names ? '' : ' <span class="wpcpm-ui-pick-bar__names">' . esc_html( implode( ', ', $names ) ) . '</span>' )
			. '<span class="wpcpm-ui-pick-bar__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span></summary></details>';
	}

	/**
	 * How many rows of a list are selected, in the bar's words: for a question the server asks about a press of the bar.
	 *
	 * @param int $on   How many in all.
	 * @param int $rest How many of them on other pages than the one the press was made on.
	 * @return string
	 */
	public static function picked( int $on, int $rest = 0 ): string {
		return sprintf( self::picked_words( $rest ), number_format_i18n( $on ) );
	}

	/**
	 * The words of `picked()`, with `%s` where the number goes: the bar's script writes it as boxes are ticked.
	 *
	 * @param int $rest How many rows are selected on other pages.
	 * @return string
	 */
	private static function picked_words( int $rest ): string {
		if ( $rest > 0 ) {
			/* translators: 1: how many rows of a list are selected, 2: how many of those are on other pages of the list, 1 or more. */
			return sprintf( __( '%1$s selected, %2$s of them on other pages', 'wpcredits-program-manager' ), '%s', number_format_i18n( $rest ) );
		}

		/* translators: %s: a number of rows of a list, 0 or more: how many are selected. The same words stand for every number. */
		return __( '%s selected', 'wpcredits-program-manager' );
	}

	/**
	 * The acts of a bar that has several: a line for each group, its name and its buttons.
	 *
	 * @param string  $name The buttons' name.
	 * @param array[] $acts `pick_bar()`'s.
	 * @return string Escaped markup.
	 */
	private static function pick_acts( string $name, array $acts ): string {
		$out = '';

		foreach ( $acts as $group ) {
			$out .= '<div class="wpcpm-ui-pick-bar__group" role="group" aria-label="' . esc_attr( (string) $group['label'] ) . '"><span class="wpcpm-ui-pick-bar__of" aria-hidden="true">' . esc_html( (string) $group['label'] ) . '</span><div class="wpcpm-ui-pick-bar__buttons">';

			foreach ( (array) $group['buttons'] as $one ) {
				$out .= self::button(
					array(
						'label' => (string) $one['label'],
						'kind'  => (string) $one['kind'],
						'type'  => 'submit',
						'name'  => $name,
						'value' => (string) $one['value'],
						'data'  => array( 'wpcpm-do' => (string) $one['value'] ),
					)
				);
			}

			$out .= '</div></div>';
		}

		return '<div class="wpcpm-ui-pick-bar__acts">' . $out . '</div>';
	}

	/**
	 * The way back to a list's bar on a phone, where the bar scrolls away with the list's start: how many rows are
	 * selected and a link to the bar, at the foot of the screen. Printed after the list. `parts.js` shows it while a row
	 * is selected and the bar is out of sight; a wide page never draws it, since its bar stays in view.
	 *
	 * @param array $args id (the bar's), label (the link's words).
	 * @return string Escaped markup.
	 */
	public static function pick_jump( array $args ): string {
		return '<div class="wpcpm-ui-pick-jump" data-wpcpm-pick-jump="' . esc_attr( (string) ( $args['id'] ?? '' ) ) . '" hidden><p class="wpcpm-ui-pick-bar__words" data-wpcpm-picked="'
			/* translators: %s: a number of rows of a list, 0 or more: how many are selected. The same words stand for every number. */
			. esc_attr__( '%s selected', 'wpcredits-program-manager' ) . '"></p><a class="wpcpm-btn wpcpm-btn--primary" href="#' . esc_attr( (string) ( $args['id'] ?? '' ) ) . '">' . esc_html( (string) ( $args['label'] ?? '' ) ) . '</a></div>';
	}

	/**
	 * The pages one record is split into (short pages, 1.123.143): a row of links under its name, the page shown marked for
	 * the eye and for a screen reader. Each page has an address of its own, so it can be sent, printed and gone back to.
	 *
	 * @param array $args label (the row's name for a screen reader: the record's), items (each: label; href; current, true for
	 *                    the page shown; count, how many a page with a list holds, 0 too, none for a page without one;
	 *                    anchors, the ids of the parts the page holds, so a link that names the view and a part and no page,
	 *                    as an email's sent before the split does, moves to it: assets/js/dashboard-open.js).
	 * @return string Escaped markup; '' for fewer than two pages.
	 */
	public static function pages( array $args ): string {
		$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
		$out   = '';

		foreach ( $items as $item ) {
			$out .= '<li><a href="' . esc_url( (string) ( $item['href'] ?? '' ) ) . '"' . ( ! empty( $item['current'] ) ? ' aria-current="page"' : '' )
				. ( ! empty( $item['anchors'] ) ? ' data-wpcpm-anchors="' . esc_attr( implode( ' ', (array) $item['anchors'] ) ) . '"' : '' ) . '>'
				. esc_html( (string) ( $item['label'] ?? '' ) )
				. ( isset( $item['count'] ) ? ' <span class="wpcpm-ui-count">' . esc_html( number_format_i18n( (int) $item['count'] ) ) . '</span>' : '' )
				. '</a></li>';
		}

		return count( $items ) < 2 ? '' : '<nav class="wpcpm-ui-pages" aria-label="' . esc_attr( (string) ( $args['label'] ?? '' ) ) . '"><ul role="list">' . $out . '</ul></nav>';
	}

	/**
	 * The facts of a record to read, side by side in as many columns as fit (short pages, 1.123.143), where a table of a name
	 * and a value a row would take a line each.
	 *
	 * @param array[] $facts Each: label; value (plain text, its line breaks kept) or html (markup the caller escaped, in its
	 *                       place); none (the words for a value that is not there, "Not recorded" without them); wide, true
	 *                       for a long one that takes the whole line.
	 * @return string Escaped markup; '' for no fact.
	 */
	public static function facts( array $facts ): string {
		$out = '';

		foreach ( $facts as $fact ) {
			$html = isset( $fact['html'] ) ? (string) $fact['html'] : nl2br( esc_html( trim( (string) ( $fact['value'] ?? '' ) ) ) );
			$none = '' === $html;
			$html = $none ? esc_html( isset( $fact['none'] ) ? (string) $fact['none'] : __( 'Not recorded', 'wpcredits-program-manager' ) ) : $html;
			$out .= '<div' . ( ! empty( $fact['wide'] ) ? ' class="wpcpm-ui-facts__wide"' : ( ! empty( $fact['long'] ) ? ' class="wpcpm-ui-facts__long"' : '' ) ) . '><dt>' . esc_html( (string) ( $fact['label'] ?? '' ) ) . '</dt><dd' . ( $none ? ' class="wpcpm-ui-facts__none"' : '' ) . '>' . $html . '</dd></div>';
		}

		return '' === $out ? '' : '<dl class="wpcpm-ui-facts">' . $out . '</dl>';
	}

	/**
	 * A filter with counts (design 2.9): a named group of items, each its words and then its count chip, 4px apart, with
	 * no separator between them; the current one marked for the eye and for a screen reader.
	 *
	 * A list view that filters by link prints it above its list; with a search beside it, the caller prints the two
	 * inside `<div class="wpcpm-ui-bar">`, the filter first, the search (search()) second, which sets the filter on a
	 * line of its own and the search under it, at the start of its line, however short the filter.
	 *
	 * The filter that works in place (buttons with `aria-pressed`, rows shown and hidden by a script) is the Agreements
	 * tab's, which brings its own script; `assets/js/parts.js` holds none, so this part draws links only and does not
	 * read an `in_place` argument.
	 *
	 * @param array $args label (the group's name for a screen reader; "Show" when it is '' or not given), items (each:
	 *                    key, printed as `data-wpcpm-filter`; label, the words; count, a whole number printed as the
	 *                    site's language writes numbers; href, the address the item links to; current, true for the item
	 *                    the list shows now). A filter of links gives every item an href; an item without one is drawn
	 *                    as a span with the same classes, its words and its chip.
	 * @return string Escaped markup.
	 */
	public static function filter( array $args ): string {
		$label = (string) ( $args['label'] ?? '' );
		$label = '' !== $label ? $label : __( 'Show', 'wpcredits-program-manager' );
		$out   = '<div class="wpcpm-ui-filter" role="group" aria-label="' . esc_attr( $label ) . '">';
		foreach ( ( isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array() ) as $item ) {
			$item    = is_array( $item ) ? $item : array();
			$href    = (string) ( $item['href'] ?? '' );
			$current = ! empty( $item['current'] );
			$tag     = '' !== $href ? 'a' : 'span';
			$out    .= '<' . $tag . ' class="wpcpm-ui-filter__item' . ( $current ? ' wpcpm-ui-filter__item--current' : '' ) . '"'
				. ( '' !== $href ? ' href="' . esc_url( $href ) . '"' : '' )
				. ( $current ? ' aria-current="page"' : '' )
				. ' data-wpcpm-filter="' . esc_attr( (string) ( $item['key'] ?? '' ) ) . '">'
				// The words in a span of their own, so the hover underlines them and not the count (an underline set on
				// the flex item would reach its chip). A space between the words and the chip, so a screen reader reads
				// them as two words; the item's flex layout drops it from the drawing, where the chip's margin sets them apart.
				. '<span class="wpcpm-ui-filter__label">' . esc_html( (string) ( $item['label'] ?? '' ) ) . '</span> '
				. '<span class="wpcpm-ui-count">' . esc_html( number_format_i18n( (int) ( $item['count'] ?? 0 ) ) ) . '</span>'
				. '</' . $tag . '>';
		}
		return $out . '</div>';
	}

	/**
	 * The search field of a list view's bar (design 2.9): the field part's search box, its label over it, and beside it,
	 * where the search needs a submit, a secondary button 12px after the box, their bottoms aligned.
	 *
	 * The box is field()'s own, so the label's `for`, the box's id, its escaping and its look (40px, its border, its hover
	 * and its focus ring) are the field's; the wrapper `div.wpcpm-ui-search` sets the box 320px wide and the button
	 * beside it (assets/css/parts.css). It prints no form: the caller's form holds it, with the view's own arguments as
	 * hidden fields, and is the page's search landmark, so it carries `role="search"` (or is a `search` element) and,
	 * where a page has more than one, an accessible name of its own. With a filter beside it, the caller prints both inside `<div class="wpcpm-ui-bar">` (see filter()).
	 *
	 * The search that works in place (rows hidden by a script as a person types) is not built: no caller needs it and
	 * `assets/js/parts.js` holds no script for it, so this part does not read an `in_place` argument.
	 *
	 * @param array $args id (the box's, and the label's `for`), name (the query argument), label (the words over the box),
	 *                    value (what the search holds now), button (the submit's words; '' or none prints no button),
	 *                    hint (a sentence under the box and its button, tied to the box as every hint is; '' or none prints the
	 *                    search as it was without one).
	 * @return string Escaped markup.
	 */
	public static function search( array $args ): string {
		$button = (string) ( $args['button'] ?? '' );
		$hint   = (string) ( $args['hint'] ?? '' );
		$field  = self::field(
			array(
				'id'    => (string) ( $args['id'] ?? '' ),
				'name'  => (string) ( $args['name'] ?? '' ),
				'label' => (string) ( $args['label'] ?? '' ),
				'type'  => 'search',
				'value' => (string) ( $args['value'] ?? '' ),
				'hint'  => $hint,
			)
		);
		// The hint is the field's, printed and tied to the box as every hint is; here it is lifted out of the field and set
		// after the button, so the button stays level with the box and the hint stands under both.
		$under = '';
		if ( '' !== $hint && 1 === preg_match( '/<p class="wpcpm-ui-field__hint" id="[^"]*">.*?<\/p>/s', $field, $found ) ) {
			$under = $found[0];
			$field = str_replace( $under, '', $field );
		}
		$out = '<div class="wpcpm-ui-search">' . $field;
		if ( '' !== $button ) {
			$out .= self::button(
				array(
					'label' => $button,
					'kind'  => 'secondary',
					'type'  => 'submit',
				)
			);
		}

		return $out . $under . '</div>';
	}

	/**
	 * A head's first row: the view's title and, at its end, a small control such as Viewing as institution. The page's
	 * H1, which a screen reader alone gets, comes before it, or is all the row holds.
	 *
	 * @param string $html The row's markup, escaped by the caller.
	 * @return string Markup.
	 */
	public static function head_row( string $html ): string {
		return '<div class="wpcpm-ui-head-row">' . $html . '</div>';
	}

	/**
	 * That row's control with a link before it, such as Open the enrollment card. The two keep together.
	 *
	 * @param string $label   The link's words, plain text.
	 * @param string $href    Its address.
	 * @param string $control The control's markup, escaped by the caller.
	 * @return string Markup.
	 */
	public static function head_row_tools( string $label, string $href, string $control ): string {
		return '<div class="wpcpm-ui-head-row__tools"><a class="wpcpm-ui-head-row__link" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>' . $control . '</div>';
	}

	/**
	 * The way back to the list a page belongs to, over the page's heading. It is named as the list is named, and a screen
	 * reader hears "Back to" before the name. The caller's address brings back what the reader had chosen in the list.
	 *
	 * @param string $label The list's own name, as the menu has it ("All students").
	 * @param string $href  Its address, not escaped; '' draws nothing.
	 * @return string Escaped markup, or ''.
	 */
	public static function way_back( string $label, string $href ): string {
		if ( '' === $href ) {
			return '';
		}

		return '<p class="wpcpm-ui-back"><a href="' . esc_url( $href ) . '" aria-label="' . esc_attr(
			sprintf(
				/* translators: %s: the name of the list the link goes back to, as the menu has it. */
				__( 'Back to %s', 'wpcredits-program-manager' ),
				$label
			)
		) . '">' . WPCPM_Icons::svg( 'chevron-down', 16 ) . esc_html( $label ) . '</a></p>';
	}

	/**
	 * The head of one record's page (a student's, a mentor's, a school's, a report's): the page's name, the way back to the
	 * list, then whose page it is, as the page's heading, with the state's tag and the facts under it. A dashboard that
	 * draws its own head prints `way_back()` over the name there.
	 *
	 * @param array $args page_name (the dashboard's H1 and any control beside it, escaped markup), back (`label` and `href`,
	 *                    as `way_back()` takes them), name (plain text), id (the heading's id, for a table it names), tag
	 *                    (words, tone), facts (as item_header()'s), lede (a sentence, plain text). Each may be left out.
	 * @return string Escaped markup.
	 */
	public static function record_head( array $args ): string {
		$back  = isset( $args['back'] ) && is_array( $args['back'] ) ? $args['back'] : array();
		$id    = (string) ( $args['id'] ?? '' );
		$lede  = (string) ( $args['lede'] ?? '' );
		$facts = self::facts_html( $args['facts'] ?? array() );
		$line  = self::tag_from( $args['tag'] ?? null ) . ( '' !== $facts ? '<span class="wpcpm-ui-item__run">' . $facts . '</span>' : '' );

		return '<header class="wpcpm-head"><div class="wpcpm-head__copy">'
			. self::head_row( (string) ( $args['page_name'] ?? '' ) )
			. self::way_back( (string) ( $back['label'] ?? '' ), (string) ( $back['href'] ?? '' ) )
			. '<h2 class="wpcpm-head__title"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . self::breakable( (string) ( $args['name'] ?? '' ) ) . '</h2>'
			. ( '' !== $line ? '<p class="wpcpm-ui-item__facts">' . $line . '</p>' : '' )
			. ( '' !== $lede ? '<p class="wpcpm-head__lede">' . esc_html( $lede ) . '</p>' : '' )
			. '</div></header>';
	}

	/**
	 * The opening of the compact Viewing as control (Task 14, design 7): a GET form marked `data-wpcpm-pick-submits`,
	 * which the parts' script sends when a name is picked in its field (assets/js/parts.js).
	 *
	 * @return string Markup.
	 */
	public static function viewing_open(): string {
		return '<form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits>';
	}

	/**
	 * The compact Viewing as control's Show: a secondary button inside the wrapper the parts' script hides once a pick
	 * sends the form, so without the script the select and Show work as today's switcher's.
	 *
	 * @return string Markup.
	 */
	public static function viewing_show(): string {
		return '<span class="wpcpm-ui-viewing__show" data-wpcpm-noscript>' . self::button(
			array(
				'kind'  => 'secondary',
				'label' => __( 'Show', 'wpcredits-program-manager' ),
				'side'  => 'front',
			)
		) . '</span>';
	}
}
