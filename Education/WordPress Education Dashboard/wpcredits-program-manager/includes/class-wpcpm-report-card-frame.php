<?php
/**
 * What the Mentor Report Card and the Student Report Card draw alike in the dashboards' frame.
 *
 * The page's name, the head, the figures, the Overview's two groups, the badge's words, the choice state and
 * the language picker's markup. Each card's own class decides what goes in them; this class only draws, and
 * returns markup instead of printing it, so a card can place it. The Institution Dashboard draws the same parts
 * the same way.
 *
 * @package WPCreditsProgramManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Markup both Report Cards share.
 */
final class WPCPM_Report_Card_Frame {

	/**
	 * A row only the reader can finish: it carries the red tag.
	 */
	const KIND_WAITS = 'waits';

	/**
	 * A row that is good to know and carries its own tag.
	 */
	const KIND_NEUTRAL = 'neutral';

	/**
	 * A row that is news.
	 */
	const KIND_NEWS = 'news';

	/**
	 * The words the menu's red count carries: "1 pending", "3 pending".
	 *
	 * @param int $count How many rows wait.
	 * @return string The words, or '' for none.
	 */
	public static function badge( int $count ): string {
		if ( $count <= 0 ) {
			return '';
		}

		/* translators: %s: how many things the reader has to act on, 1 or more. The same words stand for every number. */
		return sprintf( __( '%s pending', 'wpcredits-program-manager' ), number_format_i18n( $count ) );
	}

	/**
	 * The page's one H1, the card's name, while the theme draws the page as a bare canvas.
	 *
	 * @param string $frame_page The frame's page key: `mentor` or `student`.
	 * @param string $title      The card's full name.
	 * @return string Markup, or '' when the theme's own header names the page.
	 */
	public static function page_name( string $frame_page, string $title ): string {
		if ( ! WPCPM_Dashboard_Frame::owns_page( $frame_page ) ) {
			return '';
		}

		return sprintf( '<h1 class="wpcpm-head__eyebrow">%s</h1>', esc_html( $title ) );
	}

	/**
	 * The head of a view.
	 *
	 * @param array $args {
	 *     The head.
	 *
	 *     @type string   $frame_page The frame's page key.
	 *     @type string   $page_title The card's full name, for the H1.
	 *     @type string   $title_html The title, as markup the caller escaped.
	 *     @type string   $lede       One sentence under the title, plain text, or ''.
	 *     @type string[] $facts      Facts under the title, plain text each.
	 *     @type string[] $actions    Buttons, as markup the caller built.
	 *     @type string   $media      Markup beside the copy, escaped by the caller, or ''.
	 *     @type string   $photo      A person's face beside the copy (face()), escaped by the caller, or ''; it takes
	 *                                the head's photo column in place of media.
	 *     @type string   $climb      The student's climb (climb()) after the copy, escaped by the caller, or ''; it
	 *                                takes a third column.
	 *     @type string   $viewing    The Administrator's compact Viewing as control, escaped by its renderer, or '';
	 *                                when present, it ends the head's first row, after the title.
	 * }
	 * @return string Markup.
	 */
	public static function head( array $args ): string {
		$args = array_merge(
			array(
				'frame_page' => '',
				'page_title' => '',
				'title_html' => '',
				'lede'       => '',
				'facts'      => array(),
				'actions'    => array(),
				'media'      => '',
				'photo'      => '',
				'climb'      => '',
				'viewing'    => '',
			),
			$args
		);

		$photo   = (string) $args['photo'];
		$media   = '' !== $photo ? $photo : (string) $args['media'];
		$actions = implode( '', array_map( 'strval', (array) $args['actions'] ) );
		$names   = '' !== $photo ? ' wpcpm-head--photo' : ( '' !== $media ? ' wpcpm-head--logo' : '' );
		$climb   = (string) $args['climb'];
		$viewing = (string) $args['viewing'];
		$name    = self::page_name( (string) $args['frame_page'], (string) $args['page_title'] );
		$names  .= '' !== $climb ? ' wpcpm-head--climb' : '';
		$out     = sprintf( '<header class="wpcpm-head%s">', $names );

		$out .= $media;
		$out .= '<div class="wpcpm-head__copy">';
		$title = sprintf( '<h2 class="wpcpm-head__title">%s</h2>', (string) $args['title_html'] );
		$out  .= $name . ( '' !== $viewing ? WPCPM_UI::head_row( $title . $viewing ) : $title );

		if ( '' !== (string) $args['lede'] ) {
			$out .= sprintf( '<p class="wpcpm-head__lede">%s</p>', esc_html( (string) $args['lede'] ) );
		}

		// A fact of spaces alone is no fact: it would print an empty fact and its dot.
		$facts = array_values(
			array_filter(
				array_map( 'trim', array_map( 'strval', (array) $args['facts'] ) ),
				static function ( string $fact ): bool {
					return '' !== $fact;
				}
			)
		);
		$out  .= WPCPM_UI::facts_line( $facts, 'wpcpm-head__facts' );

		if ( '' !== $actions ) {
			$out .= '<div class="wpcpm-head__actions">' . $actions . '</div>';
		}

		return $out . '</div>' . $climb . '</header>';
	}

	/**
	 * The figures band, as the concepts of 10 November 2026 draw it.
	 *
	 * @param array[] $figures Each `value` (int) and `label` (words); optional `of` (int: a target, printed small after
	 *                         the value with a bar under the label), `sub` (a muted line under the label), `sub_href`
	 *                         (where that line leads), `href` (the list the figure counts), `title` (a
	 *                         heading over the value, 1.123.145) and `rows` (what else is counted of the same people, a
	 *                         line each under the bar: `label`; `value`, a number, or words as they are; `href`, the
	 *                         list the number is of).
	 * @param string  $label   The band's name for a screen reader.
	 * @param string  $source  A line under the band that says where the figures come from, or ''.
	 * @return string Markup, or '' for no figure.
	 */
	public static function figures( array $figures, string $label, string $source = '' ): string {
		// Only a list can be a figure; one with no value counts 0, one with no label has none.
		$figures = array_values( array_filter( $figures, 'is_array' ) );

		if ( array() === $figures ) {
			return '';
		}

		$parts = array() !== array_filter( array_column( $figures, 'title' ) ) ? ' wpcpm-figures--parts' : '';
		$out   = sprintf( '<section class="wpcpm-figures wpcpm-figures--%1$d%3$s" aria-label="%2$s">', count( $figures ), esc_attr( $label ), $parts );

		foreach ( $figures as $figure ) {
			$value = isset( $figure['value'] ) ? (int) $figure['value'] : 0;
			$of    = isset( $figure['of'] ) ? (int) $figure['of'] : 0;
			$sub   = isset( $figure['sub'] ) ? trim( (string) $figure['sub'] ) : '';
			$title = isset( $figure['title'] ) ? trim( (string) $figure['title'] ) : '';
			$small = $of > 0 ? '<small> / ' . esc_html( number_format_i18n( $of ) ) . '</small>' : '';

			$out .= sprintf(
				'<div class="wpcpm-figure">%4$s<p class="wpcpm-figure__value">%1$s%2$s</p><p class="wpcpm-figure__label">%3$s</p>',
				esc_html( number_format_i18n( $value ) ),
				$small,
				self::linked( isset( $figure['label'] ) ? (string) $figure['label'] : '', (string) ( $figure['href'] ?? '' ) ),
				'' !== $title ? WPCPM_UI::heading( $title, 'h3' ) : ''
			);

			// The value says the share in words; the bar only draws it.
			if ( $of > 0 ) {
				$out .= sprintf( '<p class="wpcpm-figure__bar" aria-hidden="true"><span style="width: %d%%"></span></p>', self::share( $value, $of ) );
			}

			if ( '' !== $sub ) {
				$out .= sprintf( '<p class="wpcpm-figure__base">%s</p>', self::linked( $sub, (string) ( $figure['sub_href'] ?? '' ) ) );
			}

			$out .= self::figure_rows( isset( $figure['rows'] ) && is_array( $figure['rows'] ) ? $figure['rows'] : array() ) . '</div>';
		}

		if ( '' !== trim( $source ) ) {
			$out .= sprintf( '<p class="wpcpm-figures__source">%s</p>', esc_html( trim( $source ) ) );
		}

		return $out . '</section>';
	}

	/**
	 * The lines under a figure: its words, and at the line's end its number.
	 *
	 * @param array $rows See `figures()`; an entry that is not a list, or has no words, is left out.
	 * @return string Markup, or '' for no line.
	 */
	private static function figure_rows( array $rows ): string {
		$out = '';

		foreach ( $rows as $row ) {
			$words = is_array( $row ) ? trim( (string) ( $row['label'] ?? '' ) ) : '';

			if ( '' === $words ) {
				continue;
			}

			$value = $row['value'] ?? 0;
			$out  .= sprintf(
				'<div><dt>%1$s</dt><dd>%2$s</dd></div>',
				self::linked( $words, (string) ( $row['href'] ?? '' ) ),
				esc_html( is_int( $value ) ? number_format_i18n( $value ) : (string) $value )
			);
		}

		return '' !== $out ? '<dl class="wpcpm-figure__rows">' . $out . '</dl>' : '';
	}

	/**
	 * Words, and where they lead when an address is given.
	 *
	 * @param string $words Plain text.
	 * @param string $href  The address, or ''.
	 * @return string Escaped markup.
	 */
	private static function linked( string $words, string $href ): string {
		return '' !== $href ? '<a href="' . esc_url( $href ) . '">' . esc_html( $words ) . '</a>' : esc_html( $words );
	}

	/**
	 * A small bar with its numbers beside it: a value against a target, as a row of a table shows hours.
	 *
	 * @param int $value The value.
	 * @param int $of    The target; 0 or less for none, and then the number alone.
	 * @return string Markup.
	 */
	public static function bar( int $value, int $of ): string {
		$number = esc_html( number_format_i18n( $value ) );

		if ( $of <= 0 ) {
			return '<span class="wpcpm-bar"><span class="wpcpm-bar__num">' . $number . '</span></span>';
		}

		return sprintf(
			'<span class="wpcpm-bar"><span class="wpcpm-bar__track" aria-hidden="true"><span style="width: %1$d%%"></span></span><span class="wpcpm-bar__num">%2$s<small> / %3$s</small></span></span>',
			self::share( $value, $of ),
			$number,
			esc_html( number_format_i18n( $of ) )
		);
	}

	/**
	 * A value's share of its target, in whole percent from 0 to 100.
	 *
	 * @param int $value The value.
	 * @param int $of    The target, more than 0.
	 * @return int
	 */
	private static function share( int $value, int $of ): int {
		return (int) max( 0, min( 100, round( $value * 100 / max( 1, $of ) ) ) );
	}

	/**
	 * A person's face: the first letter of the name on the brand tint, with the photo laid over it. The photo asks for
	 * a blank image where the person has none, so the letter shows through, as the concepts draw people.
	 *
	 * @param string $name The person's name.
	 * @param string $url  The photo's address (a WordPress.org or Gravatar address), or ''.
	 * @param int    $size 28, 40, 56 or 96.
	 * @return string Markup, or '' with neither a name nor a photo. Hidden from a screen reader: the name is written
	 *                beside it.
	 */
	public static function face( string $name, string $url, int $size ): string {
		$size     = in_array( $size, array( 28, 40, 56, 96 ), true ) ? $size : 40;
		$initials = WPCPM_UI::initials( $name );
		$url      = trim( $url );

		if ( '' === $initials && '' === $url ) {
			return '';
		}

		$out = sprintf( '<span class="wpcpm-face wpcpm-face--%d" aria-hidden="true">', $size );

		if ( '' !== $initials ) {
			$out .= '<span class="wpcpm-face__initials">' . esc_html( $initials ) . '</span>';
		}

		if ( '' !== $url ) {
			$url  = (string) preg_replace( '/([?&])d=[^&]*/', '$1d=blank', $url );
			$out .= sprintf( '<img src="%1$s" alt="" width="%2$d" height="%2$d" loading="lazy" decoding="async">', esc_attr( esc_url( $url ) ), $size );
		}

		return $out . '</span>';
	}

	/**
	 * A date as a tile: the weekday over the day of the month, in the reader's time zone, and the month under both.
	 *
	 * @param int          $time  A Unix time.
	 * @param DateTimeZone $zone  The reader's time zone.
	 * @param bool         $month Whether the tile names the month. False in the older drawing, which stays as it was.
	 * @return string Markup.
	 */
	public static function date_tile( int $time, DateTimeZone $zone, bool $month = false ): string {
		return sprintf(
			'<time class="wpcpm-date-tile" datetime="%1$s"><span class="wpcpm-date-tile__day">%2$s</span><span class="wpcpm-date-tile__num">%3$s</span>%4$s</time>',
			esc_attr( (string) wp_date( 'Y-m-d', $time, $zone ) ),
			esc_html( (string) wp_date( 'D', $time, $zone ) ),
			esc_html( (string) wp_date( 'j', $time, $zone ) ),
			$month ? '<span class="wpcpm-date-tile__day">' . esc_html( (string) wp_date( 'M', $time, $zone ) ) . '</span>' : ''
		);
	}

	/**
	 * The line under **Good to know** that names the clock its times are on, when a row there gives one: a call, a
	 * session, a session to join, or a new event.
	 *
	 * @param array[] $items   The Overview's rows, as `groups()` takes them.
	 * @param int     $user_id Whose card it is: the rows' times are on their clock, whoever reads the card.
	 * @param string  $whose   As `WPCPM_Mentor_Availability::zone_sentence()` takes it.
	 * @return string Markup, or '' when no row gives a time.
	 */
	public static function times_line( array $items, int $user_id, string $whose ): string {
		foreach ( $items as $item ) {
			if ( 1 === preg_match( '/^(?:next-call$|(?:call|session|join|event)-\d)/', (string) ( $item['key'] ?? '' ) ) ) {
				return WPCPM_UI::intro( WPCPM_Mentor_Availability::zone_sentence( $user_id, $whose ) );
			}
		}

		return '';
	}

	/**
	 * The tinted box a next call stands in.
	 *
	 * @param string $html Markup the caller escaped.
	 * @return string Markup.
	 */
	public static function callout( string $html ): string {
		return '<div class="wpcpm-callout">' . $html . '</div>';
	}

	/**
	 * Where each node of the climb sits on its 380 by 240 drawing, by how many steps there are: the concepts' four
	 * points, and the same path's ends and middle for fewer.
	 */
	const CLIMB_POINTS = array(
		2 => array( array( 28, 214 ), array( 338, 62 ) ),
		3 => array( array( 28, 214 ), array( 183, 146 ), array( 338, 62 ) ),
		4 => array( array( 28, 214 ), array( 152, 170 ), array( 262, 118 ), array( 338, 62 ) ),
	);

	/**
	 * The student's climb, as the concepts draw it beside the head: a path through the steps, solid to the current one
	 * and dashed after it, ending in a flag, under the homepage's step card.
	 *
	 * The drawing is for the eye only; the card says the same in words: which step of how many, its name, and the line.
	 * The current step's dot pulses, clicking it shows a wapuu standing on it for a few seconds, and the flag
	 * sets off confetti when clicked, through the `wpcpm/cheer` store (`assets/js/cheer.js`), which the page that draws
	 * the climb loads.
	 *
	 * @param string[] $names   The steps' names, plain text, in order; the last is the flag's.
	 * @param int      $current The current step, counted from 0.
	 * @param string   $line    The card's line under the name, plain text.
	 * @param string   $href    Where the line leads, or ''.
	 * @return string Markup, or '' for fewer than two steps, more than four, or a current step outside them.
	 */
	public static function climb( array $names, int $current, string $line, string $href = '' ): string {
		$names = array_values( array_map( 'strval', $names ) );
		$count = count( $names );

		if ( ! isset( self::CLIMB_POINTS[ $count ] ) || $current < 0 || $current >= $count ) {
			return '';
		}

		$points = self::CLIMB_POINTS[ $count ];
		$last   = $count - 1;
		$svg    = '';

		if ( $current > 0 ) {
			$svg .= '<path class="wpcpm-climb__done" d="' . self::climb_line( $points, 0, $current ) . '"/>';
		}

		if ( $current < $last ) {
			$svg .= '<path class="wpcpm-climb__ahead" d="' . self::climb_line( $points, $current, $last ) . '"/>';
		}

		$labels = '';

		foreach ( $points as $i => $point ) {
			list( $x, $y ) = $point;

			$state  = $i < $current ? ' wpcpm-climb__node--done' : ( $i === $current ? ' wpcpm-climb__node--current' : '' );
			$state .= $i === $last ? ' wpcpm-climb__goal' : '';
			$svg   .= '<g class="wpcpm-climb__node' . $state . '">';

			// The flag sets off a little confetti above it when clicked (owner, 14 Dec 2026): a pointer target only,
			// an invisible area round the pole and the flag, as the drawing is hidden from screen readers.
			if ( $i === $last ) {
				$svg .= sprintf( '<rect class="wpcpm-climb__hit" x="%1$d" y="%2$d" width="44" height="56"/>', $x - 12, $y - 48 );
				$svg .= sprintf( '<line x1="%1$d" y1="%2$d" x2="%1$d" y2="%3$d"/>', $x, $y, $y - 42 );
				$svg .= sprintf( '<path class="wpcpm-climb__flag" d="M%1$d %2$d L%3$d %4$d L%1$d %5$d Z"/>', $x, $y - 42, $x + 26, $y - 35, $y - 28 );
			}

			if ( $i < $current ) {
				$svg .= sprintf( '<circle cx="%1$d" cy="%2$d" r="9"/><path d="M%3$s %2$d l3 3 l6 -6.5"/>', $x, $y, $x - 4.5 );
			} elseif ( $i === $current ) {
				// The halo behind the current step's dot pulses (owner, 14 Dec 2026), unless the reader asks for less motion.
				$svg .= sprintf( '<circle class="wpcpm-climb__pulse" cx="%1$d" cy="%2$d" r="10"/><circle cx="%1$d" cy="%2$d" r="10"/><circle class="wpcpm-climb__core" cx="%1$d" cy="%2$d" r="4"/>', $x, $y );

				// Clicking the dot shows the wapuu (owner, 14 Dec 2026): a pointer target only, like the flag. On the last
				// step the dot is the flag's, and the flag's confetti has the click.
				if ( $i !== $last ) {
					$svg .= sprintf( '<circle class="wpcpm-climb__hit" cx="%1$d" cy="%2$d" r="18"/>', $x, $y );
				}
			} else {
				$svg .= sprintf( '<circle cx="%1$d" cy="%2$d" r="%3$d"/>', $x, $y, $i === $last ? 5 : 7 );
			}

			$svg .= '</g>';

			// The first name under its node, the last beside the flag, every other one to the right of its node.
			$at      = 0 === $i ? array( $x - 12, $y + 22, '' ) : ( $i === $last ? array( $x - 10, $y - 30, ' text-anchor="end"' ) : array( $x + 14, $y + 23, '' ) );
			$labels .= sprintf(
				'<text class="wpcpm-climb__label%1$s" x="%2$d" y="%3$d"%4$s>%5$s</text>',
				$i === $current ? ' wpcpm-climb__label--current' : '',
				$at[0],
				$at[1],
				$at[2],
				esc_html( $names[ $i ] )
			);
		}

		// The wapuu who cheers the student on when the current step's dot is clicked: for the eye only, as the drawing is,
		// and drawn hidden until then. Not on the last step, whose click belongs to the flag.
		$wapuu = '';

		if ( $current < $last ) {
			$wapuu = '<span class="wpcpm-climb__wapuu" aria-hidden="true" hidden>'
				. '<img src="' . esc_url( WPCPM_PLUGIN_URL . 'assets/images/wapuu-climbing.webp' ) . '" alt="" width="56" height="59" decoding="async"></span>';
		}

		return '<div class="wpcpm-climb" data-wp-interactive="wpcpm/cheer" data-wp-on--click="actions.tap"><svg class="wpcpm-climb__path" viewBox="0 0 380 240" aria-hidden="true" focusable="false">'
			. $svg . $labels . '</svg>' . $wapuu
			. '<p class="wpcpm-climb__card"><span class="wpcpm-climb__small">'
			/* translators: 1: the current step's number, 2: how many steps there are. */
			. esc_html( sprintf( __( 'Step %1$d of %2$d', 'wpcredits-program-manager' ), $current + 1, $count ) )
			. '</span><span class="wpcpm-climb__name">' . esc_html( $names[ $current ] ) . '</span>'
			. '<span class="wpcpm-climb__line">' . self::linked( $line, $href ) . '</span></p></div>';
	}

	/**
	 * The climb's line from one node to another, a smooth curve through the nodes between (Catmull-Rom as cubic
	 * Bézier segments, so the solid and the dashed parts meet on one path).
	 *
	 * @param array<int, int[]> $points The nodes, x and y each.
	 * @param int               $from   The first node.
	 * @param int               $to     The last node.
	 * @return string An SVG path's d.
	 */
	private static function climb_line( array $points, int $from, int $to ): string {
		$last = count( $points ) - 1;
		$d    = 'M' . $points[ $from ][0] . ' ' . $points[ $from ][1];

		for ( $i = $from; $i < $to; $i++ ) {
			$before = $points[ max( 0, $i - 1 ) ];
			$here   = $points[ $i ];
			$next   = $points[ $i + 1 ];
			$after  = $points[ min( $last, $i + 2 ) ];
			$d     .= sprintf(
				' C %d %d, %d %d, %d %d',
				round( $here[0] + ( $next[0] - $before[0] ) / 6 ),
				round( $here[1] + ( $next[1] - $before[1] ) / 6 ),
				round( $next[0] - ( $after[0] - $here[0] ) / 6 ),
				round( $next[1] - ( $after[1] - $here[1] ) / 6 ),
				$next[0],
				$next[1]
			);
		}

		return $d;
	}

	/**
	 * A student's steps as a row of dots, as the concepts draw them in the mentor's table: filled up to the current one,
	 * which is ringed, joined by a line solid out of a step done and dashed ahead, with the current step's name.
	 *
	 * The dots and the name are for the eye; a screen reader hears the name and the step in words once.
	 *
	 * @param string[] $names   The steps' names, plain text, in order.
	 * @param int      $current The current step, counted from 0.
	 * @return string Markup, or '' with no steps or a current step outside them.
	 */
	public static function steps( array $names, int $current ): string {
		$names = array_values( array_map( 'strval', $names ) );
		$count = count( $names );

		if ( 0 === $count || $current < 0 || $current >= $count ) {
			return '';
		}

		$dots = '';

		for ( $i = 0; $i < $count; $i++ ) {
			$dots .= '<i class="wpcpm-steps__dot' . ( $i < $current ? ' wpcpm-steps__dot--done' : ( $i === $current ? ' wpcpm-steps__dot--current' : '' ) ) . '"></i>';
		}

		return '<span class="wpcpm-steps"><span class="wpcpm-steps__dots" aria-hidden="true">' . $dots . '</span>'
			. '<span class="wpcpm-steps__label" aria-hidden="true">' . esc_html( $names[ $current ] ) . '</span>'
			. '<span class="screen-reader-text">'
			/* translators: 1: the current step's name, 2: its number, 3: how many steps there are. */
			. esc_html( sprintf( __( '%1$s, step %2$d of %3$d', 'wpcredits-program-manager' ), $names[ $current ], $current + 1, $count ) )
			. '</span></span>';
	}

	/**
	 * The Overview's two groups: what waits for the reader, then what is good to know.
	 *
	 * @param string  $frame_page The frame's page key.
	 * @param array[] $items      Each `key`, `href`, `title`, `why`, `action`, `kind` (a KIND_ constant), `tag`,
	 *                            `count` and `markup` (a finished control, escaped by the caller, or '').
	 * @param array   $leads      Optional `waiting` and `known`: markup the caller escaped, printed under the
	 *                            group's heading before its rows.
	 * @return string Markup.
	 */
	public static function groups( string $frame_page, array $items, array $leads = array() ): string {
		$waits  = array();
		$tagged = array();
		$news   = array();
		$plain  = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$tag  = isset( $item['tag'] ) ? (string) $item['tag'] : '';
			$kind = isset( $item['kind'] ) ? (string) $item['kind'] : self::KIND_NEUTRAL;

			if ( self::KIND_WAITS === $kind ) {
				$waits[] = $item;
			} elseif ( self::KIND_NEWS === $kind ) {
				$news[] = $item;
			} elseif ( '' !== $tag ) {
				$tagged[] = $item;
			} else {
				$plain[] = $item;
			}
		}

		$lead_waiting = isset( $leads['waiting'] ) ? (string) $leads['waiting'] : '';
		$lead_known   = isset( $leads['known'] ) ? (string) $leads['known'] : '';
		$known        = array_merge( $tagged, $news, $plain );
		$slug         = sanitize_key( $frame_page );

		$out = self::group(
			'waiting',
			'wpcpm-' . $slug . '-overview-waiting',
			__( 'Waiting for you', 'wpcredits-program-manager' ),
			$lead_waiting,
			$waits,
			__( 'Nothing waits for you.', 'wpcredits-program-manager' )
		);

		if ( '' !== $lead_known || array() !== $known ) {
			$out .= self::group( 'known', 'wpcpm-' . $slug . '-overview-known', __( 'Good to know', 'wpcredits-program-manager' ), $lead_known, $known, '' );
		}

		return $out;
	}

	/**
	 * The choice an Administrator with nobody chosen is drawn: the head, then the switcher.
	 *
	 * @param string $frame_page The frame's page key.
	 * @param string $page_title The card's full name.
	 * @param string $title      The state's title, plain text.
	 * @param string $lede       One sentence under it.
	 * @param string $switcher   The switcher's markup, escaped by its own class.
	 * @return string Markup.
	 */
	public static function choice( string $frame_page, string $page_title, string $title, string $lede, string $switcher ): string {
		return self::head(
			array(
				'frame_page' => $frame_page,
				'page_title' => $page_title,
				'title_html' => esc_html( $title ),
				'lede'       => $lede,
			)
		) . '<div class="wpcpm-report-card__choice">' . $switcher . '</div>';
	}

	/**
	 * One group: a section with its heading, its lead and its rows, or its quiet line.
	 *
	 * @param string  $key   `waiting` or `known`, after `wpcpm-report-card__` in the section's class.
	 * @param string  $id    The heading's id.
	 * @param string  $title The heading.
	 * @param string  $lead  Markup printed under the heading, or ''.
	 * @param array[] $rows  The rows.
	 * @param string  $quiet The line for a group with no lead and no row, or ''.
	 * @return string Markup.
	 */
	private static function group( string $key, string $id, string $title, string $lead, array $rows, string $quiet ): string {
		$out  = sprintf( '<section class="wpcpm-report-card__%1$s" aria-labelledby="%2$s">', esc_attr( $key ), esc_attr( $id ) );
		$out .= WPCPM_UI::heading( $title, 'h2', $id );
		$out .= $lead;

		if ( array() === $rows ) {
			if ( '' === $lead && '' !== $quiet ) {
				$out .= sprintf( '<p class="wpcpm-overview__quiet">%s</p>', esc_html( $quiet ) );
			}

			return $out . '</section>';
		}

		$out .= WPCPM_UI::list_open();

		foreach ( $rows as $row ) {
			$out .= self::row( $row );
		}

		return $out . WPCPM_UI::list_close() . '</section>';
	}

	/**
	 * One row of a group.
	 *
	 * @param array $item The item, as `groups()` takes it.
	 * @return string Markup.
	 */
	private static function row( array $item ): string {
		$tag    = isset( $item['tag'] ) ? (string) $item['tag'] : '';
		$why    = isset( $item['why'] ) ? (string) $item['why'] : '';
		$markup = isset( $item['markup'] ) ? (string) $item['markup'] : '';
		$href   = isset( $item['href'] ) ? (string) $item['href'] : '';
		$action = isset( $item['action'] ) ? (string) $item['action'] : '';
		$args   = array(
			'name_html' => WPCPM_UI::breakable( isset( $item['title'] ) ? (string) $item['title'] : '' ),
			'facts'     => '' !== $why ? array( $why ) : array(),
			'actions'   => array(),
		);

		if ( '' !== $tag ) {
			$args['tag'] = array(
				'words' => $tag,
				'tone'  => isset( $item['kind'] ) && self::KIND_WAITS === $item['kind'] ? 'red' : '',
			);
		}

		if ( '' !== $markup ) {
			$args['actions'] = array( $markup );
		} elseif ( '' !== $href && '' !== $action ) {
			$args['actions'] = array(
				WPCPM_UI::button(
					array(
						'kind'  => 'secondary',
						'href'  => $href,
						'label' => $action,
						'side'  => 'front',
					)
				),
			);
		}

		return WPCPM_UI::row( $args );
	}
}
