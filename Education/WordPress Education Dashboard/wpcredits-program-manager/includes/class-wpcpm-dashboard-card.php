<?php
/**
 * The dashboards' card shell: the section, the disclosure, the summary row and the body, the
 * group a page draws its cards in, and the script that opens a card a link lands on.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one shell every card on the Sponsor Dashboard and the Administrator Dashboard is drawn in.
 *
 * A card is a section around a disclosure: the section carries the card rhythm the theme draws
 * (the rule above it, the room), and the disclosure only folds. On the Sponsor Dashboard the
 * section is `<section class="wpcpm-sponsor__card">` and the disclosure's id is the card's anchor,
 * `wpcpm-sponsor-<key>`, where `WPCPM_Sponsors_Dashboard::leave()`, the mails and the
 * Administrator Dashboard land. On the Administrator Dashboard the anchor is `wpcpm-<key>`, on the
 * section, and the section and the disclosure carry that page's classes: its mails, the wp-admin
 * screens and every decision's way back (`WPCPM_Return`) land on those anchors, and its stylesheets
 * key on those classes, as they did while that page drew its cards with a helper of its own. So
 * what differs between the two pages is asked of this one shell, never drawn by a second one: what
 * the anchor starts with, the element that carries it, and a class for the section and for the
 * disclosure. Every card on both pages drew its own copy of the markup until each drew it here, so
 * the row a closed card shows can grow in one place for all of them: a count beside the title, one
 * phrase saying what the card holds, and an action. The phrase's and the action's classes keep the
 * names the Sponsor Dashboard gave them, on both pages, since the theme's rules for them are
 * written against those names.
 *
 * The action sits after the fold, inside the section, never in the summary: a control inside the
 * summary would be a second interactive element inside the toggle, and anything else inside a
 * closed disclosure is hidden. It links to the card's own anchor unless it names an address of its
 * own, and `assets/js/dashboard-open.js` opens the card a link lands on, on either page. It is
 * printed for every card that has one, drawn open or folded, and shown only while its card is
 * folded. One rule in each page's stylesheets hides it once the card's disclosure is open, whatever
 * opened it, a flash or a press in the browser: in the plugin's `sponsor.css` on the Sponsor
 * Dashboard and its `administrator.css` on the Administrator Dashboard, whose actions lead to the
 * card's home in wp-admin, and, on both pages, in the theme's. An open card's body is on screen,
 * holding what the card holds, and an action after the body would come last in the reading and
 * focus order while drawn beside the title; hidden, it is out of both. Words saying what the link
 * does, naming its card or where it goes, may follow its label inside the link, visually hidden, so
 * a link read out of its row, in a screen reader's list of links, stands alone.
 *
 * While the surface drawing is on the shared parts (`WPCPM_UI::on()`, the Administrator Dashboard once its
 * switch is on), the shell prints the parts' card fold instead (`open_parts()`, `close_parts()`): the same
 * anchor on the same element, the head through `WPCPM_UI::fold_head()`, the help link beside the disclosure with
 * a copy as the body's first line for the phone, and the action as the quiet button except on the Overview's
 * rows, which open in place on their cue. Every other surface, and every page while the switch is empty, gets
 * the markup described above, byte for byte.
 *
 * A card calls `open()`, prints its body, then calls `close()`, which prints the action of the
 * card it closes. A page that is split into pages of its own draws through `view()`, which leaves the
 * fold out of a page that holds one card (1.123.145): the card's content stands open under the page's
 * name, at the card's anchor. A page draws its cards in groups through `group()`, one shape for both pages,
 * and asks `enqueue_opener()` for the script that opens a card a link lands on.
 */
final class WPCPM_Dashboard_Card {

	/** The handle the dashboards' opener, `assets/js/dashboard-open.js`, is registered under. */
	const OPENER = 'wpcpm-dashboard-open';

	/**
	 * The flash channel a handler names the card it goes back to on, by the card's anchor, beside the
	 * outcome it flashes on its own channel (`target()`, 1.123.58).
	 */
	const TARGET = 'card-target';

	/**
	 * The flash channel beside `TARGET` for the one item of that card a press was made on, by its post ID (1.123.145).
	 */
	const ITEM = 'card-item';

	/** What a page prints where its outcome used to go, until `settle()` fills or clears it. */
	const SLOT = '<!-- wpcpm-card-message -->';

	/** The tones a message carries, each with the role a screen reader hears it with. */
	const TONES = array(
		'success' => 'status',
		'info'    => 'status',
		'warning' => 'status',
		'error'   => 'alert',
	);

	/**
	 * The one outcome the page holds, for the card it names (`hold()`): `anchor`, `tone`, `text`, and
	 * whether a card printed it yet. Null while the page holds none.
	 *
	 * @var array|null
	 */
	private static $held = null;

	/**
	 * The card and the item the last press was made on, as `targeted()` took them: `names()` answers from it.
	 *
	 * @var array{0: string, 1: int}
	 */
	private static $named = array( '', 0 );

	/**
	 * What each card opened and not yet closed asked for, the innermost last, so `close()` prints
	 * the action of the card it closes.
	 *
	 * @var array[]
	 */
	private static $opened = array();

	/**
	 * How long the oldest item of a card has waited, by the card's anchor, which the card's row prints
	 * after its phrase: the Administrator Dashboard's Waiting group sets it from what it read (`age()`,
	 * 1.123.69).
	 *
	 * @var array<string, string>
	 */
	private static $ages = array();

	/**
	 * Whether `fold()` is on: every card drawn then is drawn folded unless it holds the page's outcome (the
	 * Administrator Dashboard's Overview, 1.123.69).
	 *
	 * @var bool
	 */
	private static $folded = false;

	/**
	 * The words a folded card's row shows as its cue while `fold()` is on, such as "Review"; '' for none.
	 *
	 * @var string
	 */
	private static $cue = '';

	/**
	 * Whether `unfold()` is on: every card drawn then is drawn open (the Sponsor Dashboard's views, 1.123.80).
	 *
	 * @var bool
	 */
	private static $unfolded = false;

	/**
	 * While a view is being drawn (`view()`): each card of it, in order, with its opening and its closing markup drawn
	 * twice, as the fold (`fold`) and as the plain section a card alone on its page is (`page`). Null outside a view.
	 *
	 * @var array[]|null
	 */
	private static $drawn = null;

	/**
	 * The opener, for a page that draws its cards in this shell: a browser that follows a link to a
	 * closed card leaves it closed, and the opener opens the card a tile, a row's action, a link in a
	 * mail or a decision's way back lands on, on either page. The Institution Dashboard asks for it
	 * too: its folded parts are drawn by their own cards, in the same shape (a section whose first
	 * child is the disclosure), and a link to one, `#wpcpm-import` for Enroll students, opens it.
	 * Registered once, in the footer and depending on nothing, unless something registered the handle
	 * first, whose registration is the one enqueued.
	 */
	public static function enqueue_opener() {
		if ( ! wp_script_is( self::OPENER, 'registered' ) ) {
			wp_register_script( self::OPENER, WPCPM_PLUGIN_URL . 'assets/js/dashboard-open.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( self::OPENER );
	}

	/**
	 * Name the card a handler goes back to, for the outcome it flashes (1.123.58): a handler that
	 * redirects to `#<anchor>` calls this with the anchor, so the page prints the outcome inside that
	 * card. The Administrator Dashboard's way back calls it for every decision (`WPCPM_Return::url()`),
	 * and the Sponsor Dashboard's `leave()` for every card.
	 *
	 * @param string $anchor The card's anchor, such as `wpcpm-sponsor-offers` or `wpcpm-reports`.
	 * @param int    $item   The item of the card the press was made on, by its post ID, whose line the page then draws
	 *                       open (`names()`); 0 for none.
	 */
	public static function target( $anchor, $item = 0 ) {
		WPCPM_Flash::set( self::TARGET, sanitize_html_class( (string) $anchor ) );

		if ( (int) $item > 0 ) {
			WPCPM_Flash::set( self::ITEM, (int) $item );

			return;
		}

		// One left by a press whose page never came would open a line this press has nothing to do with.
		WPCPM_Flash::take( self::ITEM );
	}

	/**
	 * The anchor of the card the page's outcome is held for, while it is not printed yet, or '' (1.123.69):
	 * a page that draws only some of its cards draws this one too, so the outcome is said on it.
	 *
	 * @return string
	 */
	public static function held_anchor() {
		return is_array( self::$held ) && empty( self::$held['printed'] ) && isset( self::$held['anchor'] ) ? (string) self::$held['anchor'] : '';
	}

	/**
	 * The card the last handler named, taken once, or ''.
	 *
	 * @return string
	 */
	public static function targeted() {
		$anchor = sanitize_html_class( (string) WPCPM_Flash::take( self::TARGET ) );
		$item   = WPCPM_Flash::take( self::ITEM );

		self::$named = array( $anchor, is_scalar( $item ) ? (int) $item : 0 );

		return $anchor;
	}

	/**
	 * Whether the last press was made on this item of this card (1.123.145): its line is then drawn open, so what the
	 * card says at its top is about something in sight.
	 *
	 * @param string $anchor The card's anchor, such as `wpcpm-requests`.
	 * @param int    $item   The item's post ID.
	 * @return bool
	 */
	public static function names( $anchor, $item ): bool {
		return (int) $item > 0 && array( (string) $anchor, (int) $item ) === self::$named;
	}

	/**
	 * The item of this card the last press was made on (1.123.145), for a card that draws one it would not list anymore.
	 *
	 * @param string $anchor The card's anchor, such as `wpcpm-sponsor-events`.
	 * @return int The item's post ID, or 0 for none and for a press on another card.
	 */
	public static function named_item( $anchor ): int {
		return self::names_card( $anchor ) ? max( 0, (int) self::$named[1] ) : 0;
	}

	/**
	 * Whether the last press was made on this card, whichever of its items it was made on (1.123.145).
	 *
	 * @param string $anchor The card's anchor, such as `wpcpm-sponsor-events`.
	 * @return bool
	 */
	public static function names_card( $anchor ): bool {
		return '' !== (string) $anchor && (string) $anchor === self::$named[0];
	}

	/**
	 * How long something has waited, in whole days: "Waiting since today", "9 days waiting". The one wording of it, on
	 * a card's row (`age()`) and on an item's line (`waiting_item()`).
	 *
	 * @param int $since When it came in, a Unix time.
	 * @return string Plain text; '' for a time that is not known.
	 */
	public static function waited( $since ): string {
		if ( (int) $since <= 0 ) {
			return '';
		}

		$days = max( 0, (int) floor( ( time() - (int) $since ) / DAY_IN_SECONDS ) );

		return 0 === $days
			? __( 'Waiting since today', 'wpcredits-program-manager' )
			/* translators: %s: a number of days. */
			: sprintf( _n( '%s day waiting', '%s days waiting', $days, 'wpcredits-program-manager' ), number_format_i18n( $days ) );
	}

	/**
	 * One waiting item of a card as a closed line (1.123.145), the one shape on every card: an inner fold whose head
	 * says the name, its state and how long it has waited, and which opens on what the card draws of it.
	 *
	 * The card asks for the line open when the item is the first of its list, or the one a link or the last press names.
	 *
	 * @param array    $item {
	 *     The line.
	 *
	 *     @type string $name      The name, as text.
	 *     @type string $mark      Markup after the name, already escaped, such as the Test mark.
	 *     @type string $kind      What is asked, as text, before how long it has waited; '' for a card of one kind.
	 *     @type string $kind_html The same as markup, already escaped, in its place.
	 *     @type int    $since     When it came in, a Unix time; 0 when that is not known.
	 *     @type string $state     Its state, as text, drawn as a tag; '' for none.
	 *     @type string $tone      The tag's color, as `WPCPM_UI::tag()` takes it.
	 *     @type bool   $open      Whether the card asks for it open.
	 * }
	 * @param callable $draw Prints what the line opens on.
	 */
	public static function waiting_item( array $item, callable $draw ): void {
		$state = (string) ( $item['state'] ?? '' );
		$kind  = (string) ( $item['kind_html'] ?? esc_html( (string) ( $item['kind'] ?? '' ) ) );

		self::item_line(
			$item,
			implode( ' · ', array_filter( array( $kind, esc_html( self::waited( (int) ( $item['since'] ?? 0 ) ) ) ) ) ),
			'' !== $state ? WPCPM_UI::tag( $state, (string) ( $item['tone'] ?? '' ) ) : '',
			$draw
		);
	}

	/**
	 * One decided item of a card as a closed line (1.123.145): the name, then what became of it and the day.
	 *
	 * @param array    $item {
	 *     The line.
	 *
	 *     @type string $name  The name, as text.
	 *     @type string $mark  Markup after the name, already escaped, such as the Test mark.
	 *     @type string $state What became of it, as text, its first letter made a capital.
	 *     @type int    $at    When, a Unix time; 0 when that is not known, and the line then says the state alone.
	 *     @type bool   $open  Whether the card asks for it open.
	 * }
	 * @param callable $draw Prints what the line opens on.
	 */
	public static function decided_item( array $item, callable $draw ): void {
		$state = (string) ( $item['state'] ?? '' );
		$state = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $state, 0, 1 ) ) . mb_substr( $state, 1 ) : ucfirst( $state );

		self::item_line( $item, esc_html( implode( ', ', array_filter( array( $state, WPCPM_Dates::day( (int) ( $item['at'] ?? 0 ) ) ) ) ) ), '', $draw );
	}

	/**
	 * An item's line and what it opens on.
	 *
	 * An item whose decision holds a refused field, or typing the page kept, is open whatever the card asks
	 * (`WPCPM_UI::decide()` prints `data-wpcpm-open` on that decision's panel): with JavaScript off nothing else would
	 * open it. The item keeps its own id inside the line, so a link to it opens the line in the browser.
	 *
	 * @param array    $item   `name`, `mark` and `open`, as `waiting_item()` takes them.
	 * @param string   $second The line's second row, escaped.
	 * @param string   $tag    `WPCPM_UI::tag()`'s markup, or ''.
	 * @param callable $draw   Prints what the line opens on.
	 */
	private static function item_line( array $item, string $second, string $tag, callable $draw ): void {
		ob_start();
		call_user_func( $draw );
		$body = (string) ob_get_clean();
		$line = WPCPM_UI::inner_open(
			array(
				'title_html'  => esc_html( (string) $item['name'] ) . (string) ( $item['mark'] ?? '' ),
				'second_html' => $second,
				'tag'         => $tag,
				'open'        => ! empty( $item['open'] ) || false !== strpos( $body, ' data-wpcpm-open' ),
			)
		);

		echo $line . $body . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in WPCPM_UI::inner_open(); the body is what the card's own printer escaped.
	}

	/**
	 * Hold the page's outcome for the card it names: `open()` prints it at the top of that card's body
	 * and draws the card open; `settle()` prints it where the page's outcome used to go when no card of
	 * that anchor was drawn, or when it names none.
	 *
	 * @param string $anchor The card's anchor, or '' for an outcome with no card.
	 * @param string $tone   A key of `TONES`; anything else is `info`.
	 * @param string $text   The sentence, as text.
	 */
	public static function hold( $anchor, $tone, $text ) {
		if ( '' === trim( (string) $text ) ) {
			self::$held = null;

			return;
		}

		self::$held = array(
			'anchor'  => (string) $anchor,
			'tone'    => isset( self::TONES[ $tone ] ) ? (string) $tone : 'info',
			'text'    => (string) $text,
			'printed' => false,
			'also'    => array(),
		);
	}

	/**
	 * Say a second sentence after the outcome held, in the same place (the fix wave of 1.123.58): a
	 * refusal from another channel that came back with it, which the page used to print beside it.
	 * With nothing held it is held itself, for the card named.
	 *
	 * @param string $anchor The card's anchor, or '', for when nothing is held.
	 * @param string $tone   A key of `TONES`; anything else is `info`.
	 * @param string $text   The sentence, as text.
	 */
	public static function also( $anchor, $tone, $text ) {
		if ( '' === trim( (string) $text ) ) {
			return;
		}

		if ( ! is_array( self::$held ) ) {
			self::hold( $anchor, $tone, $text );

			return;
		}

		self::$held['also'][] = array( isset( self::TONES[ $tone ] ) ? (string) $tone : 'info', (string) $text );
	}

	/**
	 * The markup of the outcome held: its sentence, then each said after it (`also()`).
	 *
	 * @return string
	 */
	private static function held_markup() {
		$html = self::message( self::$held['tone'], self::$held['text'], 'wpcpm-dashboard__message', isset( self::$held['lead'] ) ? (string) self::$held['lead'] : '' );

		foreach ( self::$held['also'] as $more ) {
			$html .= self::message( $more[0], $more[1] );
		}

		return $html;
	}

	/**
	 * Forget the outcome held, printed or not: for a page that renders twice in one request.
	 */
	public static function forget() {
		self::$held     = null;
		self::$named    = array( '', 0 );
		self::$ages     = array();
		self::$folded   = false;
		self::$cue      = '';
		self::$unfolded = false;
		self::$drawn    = null;
	}

	/**
	 * Draw the cards that follow folded, until called again with false. A card that holds the page's
	 * outcome is drawn open whatever this says, so the outcome is on screen.
	 *
	 * @param bool   $on  Whether to fold the cards that follow.
	 * @param string $cue Words each folded row shows as its cue, such as "Review"; '' for none.
	 */
	public static function fold( $on, $cue = '' ) {
		self::$folded = (bool) $on;
		self::$cue    = self::$folded ? (string) $cue : '';

		if ( self::$folded ) {
			self::$unfolded = false;
		}
	}

	/**
	 * Draw the cards that follow open, until called again with false (1.123.80). The owner, of the Sponsor
	 * Dashboard: "by default the tabs with information should be open, not closed". A view there holds a few
	 * cards, and each is what the reader came to that view for. The disclosures inside a card, a form behind
	 * its button or an offer's row, are the card's own and keep their own state.
	 *
	 * @param bool $on Whether to open the cards that follow.
	 */
	public static function unfold( $on ) {
		self::$unfolded = (bool) $on;

		if ( self::$unfolded ) {
			self::$folded = false;
			self::$cue    = '';
		}
	}

	/**
	 * Draw a view of a dashboard: its cards open (`unfold()`), and a card that is all the view holds with no fold at all
	 * (1.123.145). A fold there repeats the page's name in its row, and closing it empties the page. Such a card is a
	 * plain section: its anchor on the section, so a link to it still lands there, its title for a screen reader alone,
	 * its help link and its state's tag on a line over its body, and its outcome in the body as ever. Its phrase and its
	 * count are its row's, and go with it: each is said in the body or beside the page's link. A card whose phrase is said
	 * nowhere else asks for it to stay (`state_stays`), on that line.
	 *
	 * How many cards a view holds is known only once it is drawn, so each card prints a mark where its opening and its
	 * closing go, and the marks are filled at the end. A second card, or anything drawn beside the card but wrappers,
	 * keeps every card the fold it was.
	 *
	 * @param callable $draw Prints the view's cards.
	 * @return string Their markup, trimmed.
	 */
	public static function view( callable $draw ): string {
		self::$drawn = array();
		self::unfold( true );
		ob_start();

		call_user_func( $draw );

		$html  = trim( (string) ob_get_clean() );
		$drawn = self::take();
		$form  = 'fold';

		self::unfold( false );

		if ( 1 === count( $drawn ) ) {
			$from = strpos( $html, self::mark( 0, 'open' ) );
			$to   = strpos( $html, self::mark( 0, 'close' ) );

			if ( false !== $from && false !== $to && 1 === preg_match( '#^(?:\s|<div[^>]*>|</div>)*$#', substr( $html, 0, $from ) . substr( $html, $to + strlen( self::mark( 0, 'close' ) ) ) ) ) {
				$form = 'page';
			}
		}

		$fill = array();

		foreach ( $drawn as $at => $card ) {
			$fill[ self::mark( $at, 'open' ) ]  = $card['open'][ $form ];
			$fill[ self::mark( $at, 'close' ) ] = $card['close'][ $form ] ?? '';
		}

		return array() === $fill ? $html : strtr( $html, $fill );
	}

	/**
	 * The cards the view drew, in order, and the end of their gathering.
	 *
	 * @return array<int, array> Each card's `open` and `close`, by form.
	 */
	private static function take(): array {
		$drawn       = (array) self::$drawn;
		self::$drawn = null;

		return $drawn;
	}

	/**
	 * What stands for a card's opening or closing until its view is drawn whole.
	 *
	 * @param int    $at   The card's place in the view.
	 * @param string $edge `open` or `close`.
	 * @return string
	 */
	private static function mark( int $at, string $edge ): string {
		return '<!-- wpcpm-card-' . $at . '-' . $edge . ' -->';
	}

	/**
	 * The opening of a card that is all its page holds (`view()`): the section with the card's anchor, the title for a
	 * screen reader alone, a line with the phrase that stays, the state's tag and the help link when it has any, and the body's opening tag,
	 * whose first class is the fold's own, so the rules for what stands in a card's body hold here too.
	 *
	 * @param array  $args   What the card asked of the shell, merged with the defaults.
	 * @param string $anchor The card's anchor.
	 * @param bool   $parts  Whether the surface takes the shared parts.
	 * @return string Escaped markup.
	 */
	private static function page_open( array $args, $anchor, $parts ): string {
		$tag  = is_array( $args['tag'] ) && '' !== (string) ( $args['tag']['words'] ?? '' ) ? WPCPM_UI::tag( (string) $args['tag']['words'], (string) ( $args['tag']['tone'] ?? '' ) ) : '';
		$help = (string) $args['help'];
		$top  = 'wpcpm-page-card__top';

		if ( ! empty( $args['state_stays'] ) && '' !== (string) $args['state'] ) {
			$tag = '<span class="wpcpm-sponsor__state">' . esc_html( (string) $args['state'] ) . '</span>' . $tag;
		}

		if ( $parts && '' !== $help ) {
			$help = WPCPM_UI::help_link( $help );
			$top .= ' wpcpm-ui-fold__help';
		}

		return sprintf( '<section class="%1$s" id="%2$s">', esc_attr( trim( (string) $args['section_class'] . ' wpcpm-page-card' ) ), esc_attr( $anchor ) )
			. sprintf( '<h3 class="screen-reader-text" id="%1$s">%2$s</h3>', esc_attr( self::title_id( $anchor ) ), esc_html( (string) $args['title'] ) )
			. ( '' !== $tag . $help ? '<p class="' . esc_attr( $top ) . '">' . $tag . $help . '</p>' : '' )
			. sprintf( '<div class="%s">', esc_attr( ( $parts ? 'wpcpm-ui-fold__body ' : 'wpcpm-group__body ' ) . trim( (string) $args['body_class'] . ' wpcpm-page-card__body' ) ) );
	}

	/**
	 * Say on a card's row how long its oldest item has waited, such as "65 days waiting", printed in
	 * the row after the phrase. Set before the card is drawn; '' takes it back.
	 *
	 * @param string $anchor The card's anchor, its prefix and its key.
	 * @param string $words  The words, as text.
	 */
	public static function age( $anchor, $words ) {
		if ( '' === (string) $words ) {
			unset( self::$ages[ (string) $anchor ] );

			return;
		}

		self::$ages[ (string) $anchor ] = (string) $words;
	}

	/**
	 * One outcome's markup: the dashboards' message classes with the tone, the role its tone is heard
	 * with, and the mark and `tabindex` assets/js/forms.js moves the focus to on load.
	 *
	 * The Institution Dashboard's parts, which are not drawn in this shell, print their outcomes in
	 * their own message classes through the same markup (`$base`), so every dashboard's outcome is
	 * toned, heard and focused alike (IDB-09).
	 *
	 * @param string $tone A key of `TONES`; anything else is `info`.
	 * @param string $text The sentence, as text.
	 * @param string $base The message's own class, its tone after `--`: `wpcpm-dashboard__message`
	 *                     by default.
	 * @param string $lead The id of the box the sentence refused, '' for none: the sentence is then a link
	 *                     to it, as `WPCPM_Form_Errors::summary()` links its problems (`lead_to()`).
	 * @param array  $named A name the sentence holds at its one marked spot, the first `%s` of the text: `words` (the name,
	 *                      plain text) and optionally `url` (its address, plain; http or https only, any other prints the name
	 *                      without a link). The renderer escapes both (`esc_html()`, `esc_url()`) and puts the name, linked
	 *                      when it has an address, into the escaped sentence, which is never run through `sprintf()`, so any
	 *                      other percent sign stays as it is; with no marked spot the sentence prints alone. In place of the
	 *                      lead. An empty array, the default, prints the message as before (Institution Dashboard, Task 20: an
	 *                      address already in use names the account, linked to its profile for an Administrator).
	 * @return string
	 */
	public static function message( $tone, $text, $base = 'wpcpm-dashboard__message', $lead = '', $named = array() ) {
		$tone = isset( self::TONES[ $tone ] ) ? (string) $tone : 'info';
		$base = sanitize_html_class( (string) $base );
		$said = '' !== (string) $lead && class_exists( 'WPCPM_Form_Errors' )
			? WPCPM_Form_Errors::link( (string) $lead, (string) $text )
			: esc_html( (string) $text );

		if ( is_array( $named ) && isset( $named['words'] ) && is_scalar( $named['words'] ) && '' !== (string) $named['words'] ) {
			$said = self::named_sentence( (string) $text, (string) $named['words'], isset( $named['url'] ) && is_scalar( $named['url'] ) ? (string) $named['url'] : '' );
		}

		return sprintf(
			'<p class="%1$s %1$s--%2$s is-%2$s" role="%3$s" tabindex="-1" data-wpcpm-card-message>%4$s</p>',
			esc_attr( $base ),
			esc_attr( $tone ),
			esc_attr( self::TONES[ $tone ] ),
			$said
		);
	}

	/**
	 * A sentence with a name at its one marked spot (`message()`'s `named`): the sentence escaped, its first `%s` the name
	 * escaped, inside a link to its address when the address is http or https. Nothing else of the sentence is read as a
	 * placeholder.
	 *
	 * @param string $text  The sentence, plain text.
	 * @param string $words The name, plain text.
	 * @param string $url   Its address, plain, or ''.
	 * @return string Escaped markup.
	 */
	private static function named_sentence( $text, $words, $url ) {
		$name = esc_html( $words );

		if ( 1 === preg_match( '#^https?://#i', trim( $url ) ) ) {
			$name = '<a href="' . esc_url( trim( $url ) ) . '">' . $name . '</a>';
		}

		$at = strpos( $text, '%s' );

		if ( false === $at ) {
			return esc_html( $text );
		}

		return esc_html( substr( $text, 0, $at ) ) . $name . esc_html( substr( $text, $at + 2 ) );
	}

	/**
	 * Lead the outcome a card holds to the box it refused (follow-up to Task 10 of the shared parts): called
	 * by the renderer that draws a refused box inside that card, with the box's id, while the card is being
	 * drawn on the shared parts. The card's message, printed at the top of its body when the card closes, is
	 * then the refusal sentence as a link to the box, the form-errors summary's link
	 * (`WPCPM_Form_Errors::link()`); the focus on load stays on the message, and following the link puts it
	 * in the box. The first box named wins. Anywhere else (a card on today's markup, no outcome held, a card
	 * that holds none) it does nothing, so today's message is printed as it is.
	 *
	 * @param string $field_id The refused box's id, as `WPCPM_Form_Errors::attrs()` was given it.
	 */
	public static function lead_to( $field_id ) {
		if ( is_array( self::$held ) && ! empty( self::$held['drawing'] ) && '' === (string) self::$held['lead'] && '' !== (string) $field_id ) {
			self::$held['lead'] = (string) $field_id;
		}
	}

	/**
	 * Fill the page's slot once every card is drawn: with the outcome held when no card printed it,
	 * else with nothing.
	 *
	 * @param string $html The page as rendered, holding `SLOT` where its outcome used to go.
	 * @return string
	 */
	public static function settle( $html ) {
		$fill = '';

		if ( is_array( self::$held ) && ! self::$held['printed'] ) {
			$fill = self::held_markup();
		}

		self::$held = null;

		$at = strpos( (string) $html, self::SLOT );

		return false === $at ? (string) $html : substr_replace( (string) $html, $fill, $at, strlen( self::SLOT ) );
	}

	/**
	 * One group of cards: a heading and one sentence saying what the group's cards hold, over the
	 * cards, in a wrapper of its own, the one shape both dashboards draw their groups in. The cards
	 * are drawn first, into a buffer, and a group whose cards print nothing, or nothing but white
	 * space, is not printed at all, rather than a heading and a sentence over nothing. The heading
	 * wears the eyebrow the Resources and Updates headings wear (the shared `wpcpm-student__heading`
	 * class) and the sentence the note voice (`wpcpm-student__note`); what differs between the two
	 * pages is the classes after those, asked of this one printer as `open()` asks for a card's, and
	 * the wrapper's class names the group after `--`.
	 *
	 * @param array $args {
	 *     The group.
	 *
	 *     @type string   $id          The group's id, after `--` in the wrapper's class.
	 *     @type string   $title       The heading, as text.
	 *     @type string   $lead        The one sentence, as text.
	 *     @type callable $cards       What prints the group's cards.
	 *     @type string   $group_class The wrapper's class: `wpcpm-sponsor__group`, the default, the
	 *                                 Sponsor Dashboard's, or the Administrator Dashboard's
	 *                                 `wpcpm-administrator__group`.
	 *     @type string   $title_class The heading's class after the shared one:
	 *                                 `wpcpm-sponsor__group-title`, the default, or the
	 *                                 Administrator Dashboard's `wpcpm-administrator__group-title`.
	 *     @type string   $lead_class  The sentence's class after the shared one:
	 *                                 `wpcpm-sponsor__group-lead`, the default, or the
	 *                                 Administrator Dashboard's `wpcpm-administrator__group-lead`.
	 * }
	 */
	public static function group( array $args ) {
		$args = array_merge(
			array(
				'id'          => '',
				'title'       => '',
				'lead'        => '',
				'cards'       => null,
				'group_class' => 'wpcpm-sponsor__group',
				'title_class' => 'wpcpm-sponsor__group-title',
				'lead_class'  => 'wpcpm-sponsor__group-lead',
			),
			$args
		);

		ob_start();

		if ( is_callable( $args['cards'] ) ) {
			call_user_func( $args['cards'] );
		}

		$cards = (string) ob_get_clean();

		if ( '' === trim( $cards ) ) {
			return;
		}

		// On the shared parts, while the page's switch is on: the wrapper and its classes as today, which the theme's
		// rules and the views' anchors key on, with the group's part; the heading and the lead the group's own parts,
		// with no lead when there is none, and the heading's modifier when one follows (parts.css: 4px heading to lead,
		// 12px to the first row).
		if ( self::parts() ) {
			printf(
				'<div class="%1$s %1$s--%2$s wpcpm-ui-group"><h2 class="%3$s">%4$s</h2>',
				esc_attr( (string) $args['group_class'] ),
				esc_attr( (string) $args['id'] ),
				'' !== (string) $args['lead'] ? 'wpcpm-ui-group__title wpcpm-ui-group__title--lead' : 'wpcpm-ui-group__title',
				esc_html( (string) $args['title'] )
			);

			if ( '' !== (string) $args['lead'] ) {
				printf( '<p class="wpcpm-ui-group__lead">%s</p>', esc_html( (string) $args['lead'] ) );
			}

			echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The cards' own markup, each escaping what it prints, held until the group knew it had any.
			echo '</div>';

			return;
		}

		printf(
			'<div class="%1$s %1$s--%2$s"><h2 class="wpcpm-student__heading %3$s">%4$s</h2>',
			esc_attr( (string) $args['group_class'] ),
			esc_attr( (string) $args['id'] ),
			esc_attr( (string) $args['title_class'] ),
			esc_html( (string) $args['title'] )
		);
		printf( '<p class="wpcpm-student__note %1$s">%2$s</p>', esc_attr( (string) $args['lead_class'] ), esc_html( (string) $args['lead'] ) );
		echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The cards' own markup, each escaping what it prints, held until the group knew it had any.
		echo '</div>';
	}

	/**
	 * The section, the disclosure, the summary row and the body's opening tag.
	 *
	 * @param array $args {
	 *     What the card asks of the shell.
	 *
	 *     @type string     $key           The card's key: its anchor is the prefix and the key.
	 *                                     Defaults to '', which every card overrides with a class
	 *                                     constant or a literal (bin/test-dashboard-card.php reads
	 *                                     each call for it).
	 *     @type string     $title         The title, as text. Defaults to '', which every card
	 *                                     overrides with a literal.
	 *     @type int|null   $count         How many things the card holds, beside the title; null for
	 *                                     none. A zero is a count and is printed.
	 *     @type string     $shown         The words printed for the count when they are not the
	 *                                     number as it stands, such as a count past a ceiling as
	 *                                     the ceiling with a plus sign; '' for the number. Printed
	 *                                     only where there is a count.
	 *     @type bool       $open          Whether the card is drawn open.
	 *     @type bool       $stays_shut    Whether a card not open stays so in a view, which opens the others (`unfold()`):
	 *                                     one that holds a press nobody can take back. An outcome held for it opens it.
	 *     @type string     $state         One phrase for the summary, after the title; '' for none.
	 *     @type bool       $state_stays   Whether a card alone on its page (`view()`) keeps the phrase, over its
	 *                                     body, because nothing in the body says it.
	 *     @type array|null $tag           A state tag for the row, after the phrase: `words` (text) and
	 *                                     `tone` (as `WPCPM_UI::tag()` takes it), so a folded card still
	 *                                     says a state that holds, such as the record frozen for the
	 *                                     move on the Watch card; null, the default, for none. A card
	 *                                     whose oldest item's age is set (`age()`) prints the age in
	 *                                     its place.
	 *     @type array|null $action        `label`, optionally `href`, which defaults to the card's
	 *                                     own anchor, and optionally `context`, words naming what the
	 *                                     link does that follow the label for a screen reader alone;
	 *                                     null for none. An action with no label is none. It is
	 *                                     printed whether the card is drawn open or folded; the
	 *                                     stylesheets show it only while the card is folded.
	 *     @type string     $help          The card's help link, `WPCPM_Guide_Jobs::link()`'s markup, already
	 *                                     escaped; '' for none. It sits after the fold like the action,
	 *                                     never in the summary, drawn at the end of the title row by the
	 *                                     stylesheets, and is shown whether the card is open or folded.
	 *     @type string     $body_class    A class the card adds to the body after the shared one,
	 *                                     or ''.
	 *     @type string     $prefix        What the anchor starts with: `wpcpm-sponsor-`, the default,
	 *                                     the Sponsor Dashboard's, or the Administrator Dashboard's
	 *                                     `wpcpm-`.
	 *     @type string     $section_class The section's class: `wpcpm-sponsor__card`, the default, or
	 *                                     the Administrator Dashboard's `wpcpm-administrator__card`.
	 *     @type string     $details_class A class the disclosure carries before the shared two:
	 *                                     '', the default, for none, or the Administrator
	 *                                     Dashboard's `wpcpm-administrator__disclosure`. It comes
	 *                                     first so the attribute still ends in
	 *                                     `wpcpm-group__disclosure`, which the suites and the
	 *                                     theme's rules key on.
	 *     @type string     $id_on         The element the anchor is on: 'details', the default, the
	 *                                     disclosure, as the Sponsor Dashboard has it, or 'section',
	 *                                     as the Administrator Dashboard has it. Anything else is
	 *                                     'details'.
	 *     @type bool       $title_id      Whether the title's words carry an id of their own, the
	 *                                     anchor and `-title`, in a span inside the heading: false,
	 *                                     the default, or true for a card whose table's scroll box
	 *                                     is a region named by them (the Administrator Dashboard's
	 *                                     cards, 1.122.35, and the Sponsor Dashboard's Usage card).
	 *                                     The words and not the whole heading, which holds the count
	 *                                     too. The heading looks the same either way.
	 * }
	 */
	public static function open( array $args ) {
		$args = array_merge(
			array(
				'key'           => '',
				'title'         => '',
				'count'         => null,
				'shown'         => '',
				'open'          => false,
				'stays_shut'    => false,
				'state'         => '',
				'state_stays'   => false,
				'tag'           => null,
				'action'        => null,
				'help'          => '',
				'body_class'    => '',
				'prefix'        => 'wpcpm-sponsor-',
				'section_class' => 'wpcpm-sponsor__card',
				'details_class' => '',
				'id_on'         => 'details',
				'title_id'      => false,
			),
			$args
		);

		$anchor = (string) $args['prefix'] . (string) $args['key'];
		$holds  = is_array( self::$held ) && ! self::$held['printed'] && '' !== self::$held['anchor'] && self::$held['anchor'] === $anchor;

		// Folded while `fold()` is on (1.123.69); a card that holds the page's outcome is drawn open, so the
		// outcome is on screen (1.123.58).
		if ( self::$folded ) {
			$args['open'] = false;
		}

		if ( ( self::$unfolded && empty( $args['stays_shut'] ) ) || $holds ) {
			$args['open'] = true;
		}

		$parts = self::parts();
		$fold  = $parts ? self::open_parts( $args, $anchor ) : self::open_today( $args, $anchor );
		$at    = null;

		// A view's own card, not one drawn inside another: its opening is printed when the view is whole (`view()`).
		if ( is_array( self::$drawn ) && array() === self::$opened ) {
			$at = count( self::$drawn );

			self::$drawn[ $at ] = array(
				'open' => array(
					'fold' => $fold,
					'page' => self::page_open( $args, $anchor, $parts ),
				),
			);

			$fold = self::mark( $at, 'open' );
		}

		self::$opened[] = array(
			'anchor' => $anchor,
			'action' => is_array( $args['action'] ) ? $args['action'] : null,
			'help'   => (string) $args['help'],
			'parts'  => $parts,
			'at'     => $at,
			// On the parts, a card holding the outcome prints it when it closes, so a box drawn in its body
			// can lead it to itself (`lead_to()`).
			'holds'  => $parts && $holds,
		);

		echo $fold; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in open_parts() and open_today().

		if ( ! $holds ) {
			return;
		}

		self::$held['printed'] = true;

		// The outcome a handler left for this card opens its body, where the person is (SDB-01, SDB-02).
		if ( ! $parts ) {
			echo self::held_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().

			return;
		}

		// On the parts it opens the body too, but it is printed when the card closes (`close()`), in front of the body
		// held until then: a refused box drawn in the body names itself first (`lead_to()`).
		self::$held['drawing'] = true;
		self::$held['lead']    = '';

		ob_start();
	}

	/**
	 * The opening of a card in today's markup: the section, the disclosure, the summary row and the body's opening tag.
	 *
	 * @param array  $args   What the card asked of the shell, merged with the defaults.
	 * @param string $anchor The card's anchor.
	 * @return string Escaped markup.
	 */
	private static function open_today( array $args, $anchor ): string {
		// The anchor stays on the element each page has always put it on, so every link, mail and
		// redirect that lands on a card still lands where it did.
		$out = 'section' === $args['id_on']
			? sprintf( '<section class="%1$s" id="%2$s"><details', esc_attr( (string) $args['section_class'] ), esc_attr( $anchor ) )
			: sprintf( '<section class="%1$s"><details id="%2$s"', esc_attr( (string) $args['section_class'] ), esc_attr( $anchor ) );

		$out .= sprintf(
			' class="%1$s"%2$s>',
			esc_attr( trim( (string) $args['details_class'] . ' wpcpm-group wpcpm-group__disclosure' ) ),
			$args['open'] ? ' open' : ''
		);
		$out .= '<summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">';
		$out .= $args['title_id']
			? sprintf( '<span id="%1$s">%2$s</span>', esc_attr( self::title_id( $anchor ) ), esc_html( (string) $args['title'] ) )
			: esc_html( (string) $args['title'] );

		if ( null !== $args['count'] ) {
			$out .= sprintf( ' <span class="wpcpm-group__count">%s</span>', esc_html( '' !== (string) $args['shown'] ? (string) $args['shown'] : number_format_i18n( (int) $args['count'] ) ) );
		}

		$out .= '</h3>';

		// A phrase, not a paragraph: the summary holds phrasing content only, as an offer's line of
		// counts sits in its own summary on the Offers card.
		if ( '' !== (string) $args['state'] ) {
			$out .= sprintf( '<span class="wpcpm-sponsor__state">%s</span>', esc_html( (string) $args['state'] ) );
		}

		if ( isset( self::$ages[ $anchor ] ) ) {
			// The homepage's status tag, in red: what waits says so in words on a plain card, never by a colored
			// edge (the owner's choice, 10 November 2026).
			$out .= sprintf( '<span class="wpcpm-card__age wpcpm-status wpcpm-status--red">%s</span>', esc_html( self::$ages[ $anchor ] ) );
		} elseif ( is_array( $args['tag'] ) && '' !== (string) ( $args['tag']['words'] ?? '' ) ) {
			$out .= WPCPM_UI::tag( (string) $args['tag']['words'], (string) ( $args['tag']['tone'] ?? '' ) );
		}

		// The cue is words in the toggle, not a second control inside it: pressing the row opens the card.
		if ( '' !== self::$cue ) {
			$out .= sprintf( '<span class="wpcpm-card__cue" aria-hidden="true">%s</span>', esc_html( self::$cue ) );
		}

		return $out . '<span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary>'
			. sprintf( '<div class="%s">', esc_attr( trim( 'wpcpm-group__body ' . (string) $args['body_class'] ) ) );
	}

	/**
	 * Whether the surface drawing takes the shared parts (`WPCPM_UI::on()`, design 3.5): the Administrator
	 * Dashboard once its switch is on. While the switch is empty, or on a surface still off (the Sponsor
	 * Dashboard until its release), the shell prints today's markup. A page loaded without the switch's class
	 * prints today's markup too.
	 *
	 * @return bool
	 */
	private static function parts() {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on();
	}

	/**
	 * The parts' card fold (design 2.3, 4.1): the section with the page's class and `wpcpm-ui-fold-card`, the
	 * disclosure with the anchor where the page puts it, the head through `WPCPM_UI::fold_head()` (the title, the
	 * phrase or the count, the age tag, the cue, the help slot, the chevron) and the body's opening tag. The body
	 * opens with the help link's phone copy, then the outcome the card holds (`open()`, `close()`). The disclosure
	 * carries none of today's classes, so no rule written for today's card reaches it.
	 *
	 * @param array  $args   What the card asked of the shell, merged with the defaults.
	 * @param string $anchor The card's anchor.
	 * @return string Escaped markup.
	 */
	private static function open_parts( array $args, $anchor ): string {
		$section = trim( (string) $args['section_class'] . ' wpcpm-ui-fold-card' );

		if ( 'section' === $args['id_on'] ) {
			$out = sprintf( '<section class="%1$s" id="%2$s"><details class="wpcpm-ui-fold"%3$s>', esc_attr( $section ), esc_attr( $anchor ), $args['open'] ? ' open' : '' );
		} else {
			$out = sprintf( '<section class="%1$s"><details class="wpcpm-ui-fold" id="%2$s"%3$s>', esc_attr( $section ), esc_attr( $anchor ), $args['open'] ? ' open' : '' );
		}

		$count = '';

		if ( null !== $args['count'] ) {
			$count = '' !== (string) $args['shown'] ? (string) $args['shown'] : number_format_i18n( (int) $args['count'] );
		}

		$head = WPCPM_UI::fold_head(
			array(
				'size'      => 'card',
				'title'     => (string) $args['title'],
				'title_id'  => $args['title_id'] ? self::title_id( $anchor ) : '',
				'phrase'    => (string) $args['state'],
				'count'     => $count,
				'tag'       => isset( self::$ages[ $anchor ] ) ? array(
					'words' => self::$ages[ $anchor ],
					'tone'  => 'red',
				) : ( is_array( $args['tag'] ) ? $args['tag'] : null ),
				'cue'       => self::$cue,
				'help_slot' => true,
			)
		);

		$out .= '<summary class="wpcpm-ui-fold__head">' . $head . '</summary>';
		$out .= sprintf( '<div class="%s">', esc_attr( trim( 'wpcpm-ui-fold__body ' . (string) $args['body_class'] ) ) );

		// The help link's copy for the phone, where the head has no room for it: the body's first line.
		if ( '' !== (string) $args['help'] ) {
			$out .= '<p class="wpcpm-ui-fold__help wpcpm-ui-fold__help--phone">' . WPCPM_UI::help_link( (string) $args['help'] ) . '</p>';
		}

		return $out;
	}

	/**
	 * The end of the parts' card fold: the body and the disclosure, the help link laid into the head's slot by
	 * the section's grid (design builder's call 4), and the section. Nothing is printed after the fold: the foot
	 * inside the card's body is its one way out (task V1, ruling 2), so a card's `action` is today's alone.
	 *
	 * @param array $card What `open()` kept for the card.
	 * @return string Escaped markup.
	 */
	private static function close_parts( array $card ): string {
		return '</div></details>'
			. ( '' !== $card['help'] ? '<p class="wpcpm-ui-fold__help">' . WPCPM_UI::help_link( (string) $card['help'] ) . '</p>' : '' )
			. '</section>';
	}

	/**
	 * The id a card's title words carry when the card asks for one (`title_id`): its anchor and
	 * `-title`, as `wpcpm-reports-title` on the Administrator Dashboard and
	 * `wpcpm-sponsor-usage-title` on the Sponsor Dashboard. A scroll box in the card names itself by
	 * it (`aria-labelledby`).
	 *
	 * @param string $anchor The card's anchor, its prefix and its key.
	 * @return string
	 */
	public static function title_id( $anchor ) {
		return (string) $anchor . '-title';
	}

	/**
	 * The body's closing tag, the disclosure's, the action of the card this closes, and the
	 * section's. With nothing open it still ends the markup, with no action. The action is printed
	 * whatever the card's state at render, since a card opens and folds in the browser too; which
	 * of the two it is, is the stylesheets' to read, from the disclosure itself.
	 */
	public static function close() {
		$card = array_pop( self::$opened );
		$card = is_array( $card ) ? $card : array();

		if ( ! empty( $card['holds'] ) ) {
			$body = (string) ob_get_clean();

			if ( is_array( self::$held ) ) {
				self::$held['drawing'] = false;

				echo self::held_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().
			}

			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The card's body, escaped as it was drawn.
		}

		$foot = ! empty( $card['parts'] ) ? self::close_parts( $card ) : self::close_today( $card );

		if ( isset( $card['at'], self::$drawn[ $card['at'] ] ) ) {
			self::$drawn[ $card['at'] ]['close'] = array(
				'fold' => $foot,
				'page' => '</div></section>',
			);

			$foot = self::mark( $card['at'], 'close' );
		}

		echo $foot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in close_parts() and close_today().
	}

	/**
	 * The end of a card in today's markup.
	 *
	 * @param array $card What `open()` kept for the card, or none.
	 * @return string Escaped markup.
	 */
	private static function close_today( array $card ): string {
		$action = isset( $card['action'] ) && is_array( $card['action'] ) ? $card['action'] : array();
		$label  = isset( $action['label'] ) ? (string) $action['label'] : '';
		$out    = '</div></details>';

		// The help link: one small link to the card's job in the guide, a sibling of the disclosure so it
		// is never a second control inside the toggle.
		if ( '' !== (string) ( $card['help'] ?? '' ) ) {
			$out .= '<p class="wpcpm-job-link-row">' . $card['help'] . '</p>';
		}

		if ( '' !== $label ) {
			$href    = isset( $action['href'] ) && '' !== (string) $action['href'] ? (string) $action['href'] : '#' . $card['anchor'];
			$context = isset( $action['context'] ) ? trim( (string) $action['context'] ) : '';

			// The words that say what the link does are the link's own, inside it, so a screen reader
			// reads the label and them as one name; the space before them is inside the hidden span, as
			// the Reports card's buttons carry the report's title.
			$out .= sprintf(
				'<p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="%1$s">%2$s%3$s</a></p>',
				esc_url( $href ),
				esc_html( $label ),
				'' === $context ? '' : '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>'
			);
		}

		return $out . '</section>';
	}
}
