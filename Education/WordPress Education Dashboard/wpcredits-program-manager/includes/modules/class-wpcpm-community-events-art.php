<?php
/**
 * The pictures of the Events page: one for the top of each of its views, and the small drawings on the tickets.
 *
 * Each picture is a shape of words, printed in the page so that the words on it can be translated, with The Owl or Wapuu
 * as a file of its own on top. To change a character, replace its file in `assets/images/`; to change a picture, its
 * method here. All of them are drawn 560 by 310 and hidden from a screen reader: the words beside them say what they show.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the pictures.
 */
final class WPCPM_Community_Events_Art {

	/** How wide a picture is drawn. */
	const WIDE = 560;

	/** How near to an edge of the picture a label may come. */
	const EDGE = 4;

	/** The longest name of a city a picture shows, in characters. */
	const NAME = 18;

	/** How wide a character of the labels is, which are in a monospaced type. */
	const LETTER = 7.3;

	/** The small drawings, in a box of 64. */
	const ICONS = array(
		'talk'   => '<path d="M6 8h34a4 4 0 0 1 4 4v18a4 4 0 0 1-4 4H22l-9 8v-8H6a4 4 0 0 1-4-4V12a4 4 0 0 1 4-4zM50 24h8a4 4 0 0 1 4 4v18a4 4 0 0 1-4 4h-3v8l-9-8H32a4 4 0 0 1-4-4v-2M12 17h22M12 25h14"/>',
		'cup'    => '<path d="M10 24h34v20a10 10 0 0 1-10 10H20a10 10 0 0 1-10-10zM44 29h5a7 7 0 0 1 0 14h-5M21 16c-3-5 3-6 0-11M33 16c-3-5 3-6 0-11M6 60h42"/>',
		'pizza'  => '<path d="M6 19C23 4 43 4 60 19l-5 6C41 13 25 13 11 25zM13 24l20 36 20-36"/><circle cx="27" cy="30" r="3.5"/><circle cx="39" cy="28" r="3.5"/><circle cx="33" cy="41" r="3.5"/>',
		'badge'  => '<path d="M22 4l10 16L42 4M14 20h36a3 3 0 0 1 3 3v34a3 3 0 0 1-3 3H14a3 3 0 0 1-3-3V23a3 3 0 0 1 3-3zM27 27h10M20 47h24M24 53h16"/><path d="M21 40c3-6 19-6 22 0"/>',
		'laptop' => '<path d="M12 14h40a3 3 0 0 1 3 3v27H9V17a3 3 0 0 1 3-3zM3 44h58l-4 8H7zM20 24h24M20 32h14"/>',
		'plug'   => '<path d="M22 5v12M42 5v12M14 17h36v12c0 10-7 17-18 17s-18-7-18-17zM32 46v14"/>',
		'pen'    => '<path d="M44 6l14 14-34 34-18 4 4-18zM36 14l14 14M10 40l14 14"/>',
	);

	/** The words of a title that choose a small drawing, in English, as the titles that have them are. */
	const CLEAR = array(
		'pizza' => '/\bpizza\b/iu',
		'cup'   => '/\b(coffee|cafe|café)\b/iu',
		'plug'  => '/\bplugins?\b/iu',
		'talk'  => '/\b(translat(e|ing|ion|ions)|polyglots?)\b/iu',
		'pen'   => '/\bwrit(e|ing)\b/iu',
	);

	/** The stars behind the pictures. */
	const SKY = '<g fill="#9fb1ff"><circle cx="34" cy="40" r="1.8"/><circle cx="92" cy="76" r="1.4"/><circle cx="146" cy="26" r="1.6"/><circle cx="478" cy="30" r="1.7"/><circle cx="524" cy="84" r="1.3"/><circle cx="20" cy="118" r="1.1"/><circle cx="440" cy="22" r="1.1"/><circle cx="540" cy="150" r="1.2"/></g>';

	/** The spark of the high five. */
	const SPARK = 'M252 84V67M237 89l-8-13M267 89l8-13';

	/** The land of the globe, and its lines. */
	const GLOBE       = 'M150 165A130 130 0 1 0 410 165A130 130 0 1 0 150 165Z';
	const GLOBE_LINES = '<g fill="none" stroke="#000" stroke-width="5"><path d="M280 35C210 90 210 240 280 295M280 35C350 90 350 240 280 295M150 165H410M168 98H392M168 232H392"/></g>';

	/** The map The Owl holds where nothing is near, in the owl's own measures, and its eyes that look down at it. */
	const MAP = '<g fill="#eff2ff"><circle cx="23" cy="23.5" r="3.9"/><circle cx="41" cy="23.5" r="3.9"/></g><g fill="#1e1e1e"><circle cx="24" cy="26" r="3"/><circle cx="42" cy="26" r="3"/></g><g stroke="#1e1e1e" stroke-linecap="round" stroke-linejoin="round"><path fill="#fff" stroke-width="2.4" d="M0 41l20-4 24 4 20-4v17l-20 4-24-4-20 4z"/><path fill="none" stroke-width="1.4" d="M20 37v17M44 41v17"/><path fill="none" stroke="#3858e9" stroke-width="1.8" stroke-dasharray=".1 3.4" d="M6 52c6-8 12-2 18-5s10 6 16 1"/><path fill="none" stroke="#3858e9" stroke-width="2" d="M47.5 46l5 5M52.5 46l-5 5"/><path fill="#fff" stroke-width="2.2" d="M-2.5 46c4-2.5 8-.5 8 2.5s-4 4.5-8 2.5c-2-1-2-4 0-5zM66.5 42c-4-2.5-8-.5-8 2.5s4 4.5 8 2.5c2-1 2-4 0-5z"/></g>';

	/** The wing The Owl knocks on the glass with, in the owl's own measures, and the marks of a knock. */
	const WING  = '<path fill="#fff" d="M48 35c5 5 5.5 13 1.5 18-4-3-6-9-5-16c.3-2.4 1.8-3 3.5-2z"/><path fill="none" stroke="#1e1e1e" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M48 35c5 5 5.5 13 1.5 18-4-3-6-9-5-16c.3-2.4 1.8-3 3.5-2"/>';
	const KNOCK = 'M55.6 19.2l-1.3-3.2M58.8 18.2l.1-3.5M61.4 19.6l1-1.9';

	/** The steam over the cup, in three wisps. */
	const STEAM = array( 'M475 181c-8-8 8-16 0-24', 'M495 181c-8-8 8-16 0-24', 'M515 181c-8-8 8-16 0-24' );

	/** The badge The Owl wears on the stage, in the owl's own measures, the light it stands in, and the microphone. */
	const BADGE = '<path fill="none" stroke="#3858e9" stroke-width="2" d="M24 39l8 10 8-10"/><path fill="#fff" stroke="#1e1e1e" stroke-width="1.6" d="M27 48h10v8H27z"/>';
	const LIGHT = '<path fill="#eff2ff" d="M238-4h84l102 207H136z"/><ellipse cx="280" cy="203" rx="144" ry="13" fill="#fff" stroke="#c7d1ff"/>';
	const MIC   = '<g transform="translate(-4 -20)"><path fill="none" stroke="#1e1e1e" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" d="M388 224V126l-24-13M370 226h36"/><path fill="#1e1e1e" d="M367 118l-18-6a7 7 0 0 1 5-14l18 8z"/></g>';

	/** The rows of people under the stage, back to front: y, radius, pitch, first x, tint, color of the words. */
	const CROWD = array(
		array( 241, 7.5, 43, 6, '#f3f5ff', '#a9b7f4' ),
		array( 258, 9, 49, 24, '#eceffe', '#97a8f2' ),
		array( 279, 11, 57, 22, '#e3e9ff', '#8396f0' ),
	);

	/** Who of the front row stands out, counted from 0, and how. */
	const STANDS_OUT      = 3;
	const STANDS_OUT_TINT = '#b4c2ff';

	/**
	 * The picture at the top of a view.
	 *
	 * @param string $name   hands, city, land, globe, laptop, stage or hill.
	 * @param array  $labels from, to: what stands at the two ends of the way The Owl flew, a city or somebody; each can be
	 *                       left out.
	 * @return string Escaped markup, '' for a name that is none of these.
	 */
	public static function scene( string $name, array $labels ): string {
		$from = (string) ( $labels['from'] ?? '' );
		$to   = self::city_name( (string) ( $labels['to'] ?? '' ) );

		switch ( $name ) {
			case 'hands':
				return self::hands();
			case 'city':
				return self::city( $to );
			case 'land':
				return self::land( self::city_name( $from ), $to );
			case 'globe':
				return self::globe( $from, $to );
			case 'laptop':
				return self::laptop( $from );
			case 'stage':
				return self::stage();
			case 'hill':
				return self::hill();
		}

		return '';
	}

	/**
	 * The small drawing on a ticket: by a clear word of the title, else by the kind of event.
	 *
	 * @param string $kind  camp, online, or anything else for an evening with a group.
	 * @param string $title The event's title.
	 * @return string Escaped markup.
	 */
	public static function icon( string $kind, string $title ): string {
		$name = 'camp' === $kind ? 'badge' : ( 'online' === $kind ? 'laptop' : 'talk' );

		foreach ( 'camp' === $kind ? array() : self::CLEAR as $drawing => $words ) {
			if ( 1 === preg_match( $words, $title ) ) {
				$name = $drawing;
				break;
			}
		}

		return '<svg class="wpcpm-ticket__icon" viewBox="-20 -20 104 104" aria-hidden="true" focusable="false">' . self::ICONS[ $name ] . '</svg>';
	}

	/**
	 * Coming up: The Owl and Wapuu give each other a high five.
	 *
	 * @return string
	 */
	private static function hands(): string {
		$spark = '<path d="' . self::SPARK . '" stroke="%1$s" stroke-width="%2$s" stroke-linecap="round"/>';

		return self::picture(
			array(
				'body'  => 'M0 261H560V310H0Z',
				'cap'   => 'M156 132A116 116 0 1 0 388 132A116 116 0 1 0 156 132Z',
				'sky'   => self::SKY,
				'extra' => '<g class="wpcpm-scene__spark">' . sprintf( $spark, '#fff', '13' ) . sprintf( $spark, '#3858e9', '3.5' ) . '</g>'
					. '<g class="wpcpm-scene__owl">' . self::image( 'owl-high-five', 35, 28 - 8 * 3.58, 88 * 3.58, 72 * 3.58 ) . '</g>'
					. '<g class="wpcpm-scene__wapuu">' . self::wapuu( 215, 9.4, 0.36 ) . '</g>'
					. self::tag( 18, 227, _x( 'Education', 'word in a picture', 'wpcredits-program-manager' ) )
					. self::tag( 455, 227, _x( 'Community', 'word in a picture', 'wpcredits-program-manager' ), true ),
			)
		);
	}

	/**
	 * Near the school: The Owl flies to the tower of a town.
	 *
	 * @param string $to The city of the event.
	 * @return string
	 */
	private static function city( string $to ): string {
		return self::picture(
			array(
				'body'  => 'M20 310V232H74V196H122V250H150V176L186 144L222 176V232H246V310ZM338 310V206H392V236H424V158H478V218H540V310Z',
				'cap'   => 'M246 310V150H274V112L292 84L310 112V150H338V310Z',
				'route' => 'M4 170C60 84 120 86 168 108S250 110 292 62',
				'sky'   => self::SKY . self::moon( 168, 70, 62 ),
				'extra' => self::flag( 292, 84, 44 ) . self::arriving( 104, 30, 128 ) . self::tag( 354, 112, $to ),
			)
		);
	}

	/**
	 * In the country: The Owl flies over the hills from one town to the next.
	 *
	 * @param string $from The city of another event.
	 * @param string $to   The city of the event on top.
	 * @return string
	 */
	private static function land( string $from, string $to ): string {
		return self::picture(
			array(
				'body'  => 'M0 310V236C70 196 150 190 220 222S330 262 400 226S510 176 560 190V310Z',
				'cap'   => 'M400 226C440 204 510 176 560 190V310H330C350 262 360 250 400 226Z',
				'route' => 'M58 210C100 120 170 120 222 214S350 300 470 190',
				'sky'   => self::SKY . self::moon( 394, 70, 38 ),
				'extra' => self::dot( 58, 210 ) . self::dot( 222, 214 ) . self::flag( 470, 190, 150 ) . self::arriving( 78, 62, 128 ) . self::tag( 178, 230, $from ) . self::tag( 396, 112, $to, true ),
			)
		);
	}

	/**
	 * WordCamps: The Owl flies around the globe.
	 *
	 * @param string $from Who it starts from.
	 * @param string $to   The city of the WordCamp.
	 * @return string
	 */
	private static function globe( string $from, string $to ): string {
		return self::picture(
			array(
				'body'  => self::GLOBE,
				'cap'   => 'M318 170L372 150L404 196L352 262L300 236Z',
				'route' => 'M196 120C250 20 350 60 356 204',
				'hole'  => self::GLOBE_LINES,
				'sky'   => self::SKY,
				'extra' => self::dot( 196, 120 ) . self::dot( 356, 204 ) . self::arriving( 226, 16, 112 ) . self::tag( 118, 134, $from ) . self::tag( 374, 192, $to, true ),
			)
		);
	}

	/**
	 * Online: a call on a laptop, with The Owl, Wapuu and the reader on it, and a cup beside it. The cup steams, and now and
	 * then The Owl knocks on the glass, which shakes her window, or turns her head upside down and all the way round:
	 * assets/css/events.css moves them.
	 *
	 * @param string $you Who the reader is.
	 * @return string
	 */
	private static function laptop( string $you ): string {
		$tiles = '<defs><clipPath id="wpcpm-scene-a"><rect x="118" y="42" width="184" height="152" rx="5"/></clipPath><clipPath id="wpcpm-scene-b"><rect x="310" y="42" width="72" height="72" rx="5"/></clipPath><clipPath id="wpcpm-scene-c"><circle cx="346" cy="149" r="17"/></clipPath></defs>'
			. '<g class="wpcpm-scene__shakes"><g clip-path="url(#wpcpm-scene-a)"><path fill="#eff2ff" d="M118 42h184v152H118z"/><circle cx="210" cy="132" r="68" fill="#dfe6ff"/>' . self::knocking( 118, 64, 2.9 ) . '</g>'
			. self::name( 124, 48, _x( 'The Owl', 'word in a picture', 'wpcredits-program-manager' ) ) . '</g>'
			. '<g clip-path="url(#wpcpm-scene-b)"><path fill="#eff2ff" d="M310 42h72v72h-72z"/>' . self::wapuu( 284, 24.5, 0.158 ) . '</g>'
			. '<rect x="310" y="122" width="72" height="72" rx="5" fill="#eff2ff"/><circle cx="346" cy="149" r="17" fill="#c7d1ff"/>'
			. '<g clip-path="url(#wpcpm-scene-c)"><g fill="#3858e9" transform="translate(346 145) scale(.5)"><circle r="13"/><path d="M-27 50V43a27 27 0 0 1 54 0V50z"/></g></g>'
			. ( '' === $you ? '' : '<text x="346" y="184" text-anchor="middle" font-size="11" font-weight="700" fill="#1e1e1e">' . esc_html( $you ) . '</text>' );

		$steam = '<g>';

		foreach ( self::STEAM as $wisp ) {
			$steam .= '<path class="wpcpm-scene__steam" d="' . $wisp . '"/>';
		}

		$steam .= '</g>';

		return self::picture(
			array(
				'body'  => 'M0 274H560V310H0Z',
				'sky'   => self::SKY,
				'extra' => self::image( 'laptop', 0, 0, self::WIDE, 310 ) . $steam . $tiles . self::tag( 422, 92, _x( 'No shoes needed', 'word in a picture', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The program's own: The Owl on a stage, in front of people made of words.
	 *
	 * @return string
	 */
	private static function stage(): string {
		$tiny = '';
		foreach ( range( 0, 18 ) as $row ) {
			$tiny .= '<text x="' . ( -10 - $row * 31 % 70 ) . '" y="' . self::number( 200 + 6.3 * $row ) . '">' . self::words_from( $row * 3, ' / ', 210 ) . '</text>';
		}

		$out = '<defs><g id="wpcpm-scene-tiny" font-size="6.4">' . $tiny . '</g><clipPath id="wpcpm-scene-floor"><path d="M0 226.3h560v84H0z"/></clipPath></defs><g clip-path="url(#wpcpm-scene-floor)"><use href="#wpcpm-scene-tiny" fill="#a4abb5"/>';

		foreach ( self::CROWD as $row => list( $y, $r, $pitch, $first, $tint, $color ) ) {
			$people = array();
			for ( $x = $first; $x <= 590; $x += $pitch ) {
				$people[] = self::person( $x, $y, $r );
			}

			$one = '';
			if ( count( self::CROWD ) - 1 === $row ) {
				$one = '<path d="' . $people[ self::STANDS_OUT ] . '" fill="' . self::STANDS_OUT_TINT . '" stroke="#fff" stroke-width="4" paint-order="stroke"/>';
				unset( $people[ self::STANDS_OUT ] );
			}

			$shape = implode( '', $people );
			$out  .= '<clipPath id="wpcpm-scene-row-' . $row . '"><path d="' . $shape . '"/></clipPath><path d="' . $shape . '" fill="' . $tint . '" stroke="#fff" stroke-width="4" paint-order="stroke"/>'
				. '<g clip-path="url(#wpcpm-scene-row-' . $row . ')"><use href="#wpcpm-scene-tiny" fill="' . $color . '"/></g>' . $one;
		}

		return self::picture(
			array(
				'sky'   => self::LIGHT,
				'extra' => self::owl( 195, 32, 2.65, self::BADGE ) . self::MIC . $out . '</g>',
			)
		);
	}

	/**
	 * Nothing near: The Owl on a hill with a map, and a signpost that does not help.
	 *
	 * @return string
	 */
	private static function hill(): string {
		$here  = _x( 'Not here', 'word in a picture', 'wpcredits-program-manager' );
		$there = _x( 'Nor here', 'word in a picture', 'wpcredits-program-manager' );
		$sign  = '<path fill="#fff" stroke="#1e1e1e" stroke-width="1.5" d="%1$s"/><text x="%2$s" y="%3$s" font-size="12" font-weight="600" fill="#1e1e1e">%4$s</text>';
		$wide  = max( 74, self::wide( $here, self::LETTER, 16 ) );
		$left  = min( 452, self::WIDE - self::EDGE - 12 - $wide );
		$other = max( 74, self::wide( $there, self::LETTER, 16 ) );

		return self::picture(
			array(
				'body'  => 'M0 310V262C120 228 230 224 330 240S490 264 560 248V310Z',
				'sky'   => self::SKY . self::moon( 278, 120, 86 ),
				'extra' => self::owl( 190, 66, 2.75, self::MAP ) . '<path class="wpcpm-scene__pole" d="M470 262V118"/>'
					. sprintf( $sign, 'M' . $left . ' 126h' . $wide . 'l12 13-12 13h-' . $wide . 'z', $left + 11, '143.5', esc_html( $here ) )
					. sprintf( $sign, 'M488 162h-' . $other . 'l-12 13 12 13h' . $other . 'z', 488 - $other + 7, '179.5', esc_html( $there ) ),
			)
		);
	}

	/**
	 * A picture: a shape filled with words, a part of it in blue, the way The Owl flew, and what stands on it.
	 *
	 * @param array $parts body and cap, the shape and its blue part; route, the way; hole, what is cut out of the shape;
	 *                     sky, what is behind it; extra, what is on it. Each can be left out.
	 * @return string
	 */
	private static function picture( array $parts ): string {
		$parts += array(
			'body'  => '',
			'cap'   => '',
			'route' => '',
			'hole'  => '',
			'sky'   => '',
			'extra' => '',
		);
		$rows   = '';

		foreach ( range( 0, 26 ) as $row ) {
			$rows .= '<text x="' . ( -14 - $row * 23 % 64 ) . '" y="' . ( 6 + 12 * $row ) . '">' . self::words_from( $row * 3, ' // ', 150 ) . '</text>';
		}

		$cut   = ( '' === $parts['route'] ? '' : '<path d="' . $parts['route'] . '" fill="none" stroke="#000" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"/>' ) . $parts['hole'];
		$mask  = '<mask id="wpcpm-scene-%1$s" maskUnits="userSpaceOnUse" x="0" y="0" width="560" height="310">%2$s</mask>';
		$words = '' === $parts['body'] ? '' : '<defs><g id="wpcpm-scene-words">' . $rows . '</g>'
			. sprintf( $mask, 'body', '<path d="' . $parts['body'] . '" fill="#fff"/><path d="' . $parts['cap'] . '" fill="#000"/>' . $cut )
			. sprintf( $mask, 'cap', '<path d="' . $parts['cap'] . '" fill="#fff"/>' . $cut ) . '</defs>';

		return '<svg class="wpcpm-scene" viewBox="0 0 560 310" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">' . $words . $parts['sky']
			. ( '' === $words ? '' : '<use href="#wpcpm-scene-words" class="wpcpm-scene__gray" mask="url(#wpcpm-scene-body)"/><use href="#wpcpm-scene-words" class="wpcpm-scene__blue" mask="url(#wpcpm-scene-cap)"/>' )
			. ( '' === $parts['route'] ? '' : '<path class="wpcpm-scene__route" d="' . $parts['route'] . '"/>' )
			. $parts['extra'] . '</svg>';
	}

	/**
	 * The words the shapes are made of.
	 *
	 * @return string[]
	 */
	private static function words(): array {
		return array(
			_x( 'Talks', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Questions', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Coffee', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Patches', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Translations', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Stickers', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Contributor Day', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Slides', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'Pizza', 'word in a picture', 'wpcredits-program-manager' ),
			_x( 'New people', 'word in a picture', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * A row of the words, over and over, from one of them on.
	 *
	 * @param int    $first   Which one, counted from 0; past the last it goes round.
	 * @param string $between What stands between two.
	 * @param int    $length  How many characters.
	 * @return string Escaped.
	 */
	private static function words_from( int $first, string $between, int $length ): string {
		$words = self::words();
		$first = $first % count( $words );
		$round = array_merge( array_slice( $words, $first ), array_slice( $words, 0, $first ) );

		return esc_html( mb_substr( implode( $between, array_merge( $round, $round, $round, $round ) ), 0, $length, 'UTF-8' ) );
	}

	/**
	 * The outline of a person, a head over shoulders that go to the picture's foot.
	 *
	 * @param float $x The middle of the head.
	 * @param float $y The middle of the head.
	 * @param float $r The head's radius.
	 * @return string A path's data.
	 */
	private static function person( float $x, float $y, float $r ): string {
		$head = self::number( $r );
		$wide = self::number( 2.05 * $r );

		return 'M' . self::number( $x - $r ) . ' ' . self::number( $y ) . 'a' . $head . ' ' . $head . ' 0 1 0 ' . self::number( 2 * $r ) . ' 0a' . $head . ' ' . $head . ' 0 1 0-' . self::number( 2 * $r ) . ' 0z'
			. 'M' . self::number( $x - 2.05 * $r ) . ' 312V' . self::number( $y + 3.3 * $r ) . 'a' . $wide . ' ' . $wide . ' 0 0 1 ' . self::number( 4.1 * $r ) . ' 0V312z';
	}

	/**
	 * A file of `assets/images/` in a picture.
	 *
	 * @param string $name  The file, without its ending.
	 * @param float  $x     Where.
	 * @param float  $y     Where.
	 * @param float  $wide  How wide.
	 * @param float  $high  How high.
	 * @return string
	 */
	private static function image( string $name, float $x, float $y, float $wide, float $high ): string {
		return '<image href="' . esc_url( WPCPM_PLUGIN_URL . 'assets/images/' . $name . '.svg?ver=' . rawurlencode( WPCPM_VERSION ) ) . '" x="' . self::number( $x ) . '" y="' . self::number( $y ) . '" width="' . self::number( $wide ) . '" height="' . self::number( $high ) . '"/>';
	}

	/**
	 * The Owl, standing. Its file holds it twice, the second with its eyes shut: the frame shows the first.
	 *
	 * @param float  $x     Where its box of 64 begins.
	 * @param float  $y     Where its box of 64 begins.
	 * @param float  $scale How large.
	 * @param string $with  What it wears or holds, in its own measures.
	 * @return string
	 */
	private static function owl( float $x, float $y, float $scale, string $with = '' ): string {
		$size = self::number( 64 * $scale );

		return '<svg x="' . self::number( $x ) . '" y="' . self::number( $y ) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 64 64">' . self::image( 'owl', 0, 0, 128, 64 ) . '</svg>'
			. ( '' === $with ? '' : '<g transform="translate(' . self::number( $x ) . ' ' . self::number( $y ) . ') scale(' . self::number( $scale ) . ')">' . $with . '</g>' );
	}

	/**
	 * The Owl on a screen, with the wing that knocks on the glass, behind the body while it is up and before it at rest,
	 * and the head, which turns round.
	 *
	 * @param float $x     Where its box of 64 begins.
	 * @param float $y     Where its box of 64 begins.
	 * @param float $scale How large.
	 * @return string
	 */
	private static function knocking( float $x, float $y, float $scale ): string {
		$size = self::number( 64 * $scale );
		$wing = '<g class="wpcpm-scene__lift"><g class="wpcpm-scene__tap">' . self::WING . '</g></g>';

		return '<svg x="' . self::number( $x ) . '" y="' . self::number( $y ) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 64 64" overflow="visible">'
			. '<g class="wpcpm-scene__behind">' . $wing . '</g>' . self::image( 'owl-knocking', 0, 0, 64, 64 ) . '<g class="wpcpm-scene__before">' . $wing . '</g><g class="wpcpm-scene__head">' . self::image( 'owl-head', 0, 0, 64, 64 ) . '</g>'
			. '<path class="wpcpm-scene__knock" d="' . self::KNOCK . '"/></svg>';
	}

	/**
	 * Wapuu, the same drawing wherever it is. Its file begins at 72 and 138 and is 660 by 540.
	 *
	 * @param float $x     Where its measures begin.
	 * @param float $y     Where its measures begin.
	 * @param float $scale How large.
	 * @return string
	 */
	private static function wapuu( float $x, float $y, float $scale ): string {
		return self::image( 'wapuu-high-five', $x + 72 * $scale, $y + 138 * $scale, 660 * $scale, 540 * $scale );
	}

	/**
	 * The Owl on the wing, which flies in once.
	 *
	 * @param float $x    Where it stops.
	 * @param float $y    Where it stops.
	 * @param float $wide How wide.
	 * @return string
	 */
	private static function arriving( float $x, float $y, float $wide ): string {
		return '<g class="wpcpm-scene__arrives">' . self::image( 'owl-arriving', $x, $y, $wide, $wide * 2 / 3 ) . '</g>';
	}

	/**
	 * The moon.
	 *
	 * @param int $x Its middle.
	 * @param int $y Its middle.
	 * @param int $r Its radius.
	 * @return string
	 */
	private static function moon( int $x, int $y, int $r ): string {
		return '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="#eff2ff" stroke="#c7d1ff"/>';
	}

	/**
	 * A place on the way.
	 *
	 * @param int $x Where.
	 * @param int $y Where.
	 * @return string
	 */
	private static function dot( int $x, int $y ): string {
		return '<circle class="wpcpm-scene__dot" cx="' . $x . '" cy="' . $y . '" r="6"/>';
	}

	/**
	 * The flag where the way ends.
	 *
	 * @param int $x    Where its pole stands.
	 * @param int $foot The pole's foot.
	 * @param int $top  The pole's top.
	 * @return string
	 */
	private static function flag( int $x, int $foot, int $top ): string {
		return '<path class="wpcpm-scene__pole" d="M' . $x . ' ' . $foot . 'V' . $top . '"/><path class="wpcpm-scene__flag" d="M' . $x . ' ' . $top . 'l26 8-26 8z"/>';
	}

	/**
	 * A label, its box as wide as its words, moved in where it would leave the picture.
	 *
	 * @param int    $x     Where.
	 * @param int    $y     Where.
	 * @param string $words The words; '' for no label.
	 * @param bool   $blue  Whether it is the blue one.
	 * @return string
	 */
	private static function tag( int $x, int $y, string $words, bool $blue = false ): string {
		if ( '' === $words ) {
			return '';
		}

		$wide = self::wide( $words, self::LETTER, 20 );
		$x    = max( self::EDGE, min( $x, self::WIDE - self::EDGE - $wide ) );

		return '<g class="wpcpm-scene__tag' . ( $blue ? ' wpcpm-scene__tag--blue' : '' ) . '"><rect x="' . $x . '" y="' . $y . '" width="' . $wide . '" height="26" rx="2"/><text x="' . ( $x + 10 ) . '" y="' . self::number( $y + 17.5 ) . '">' . esc_html( $words ) . '</text></g>';
	}

	/**
	 * The name on a window of the call.
	 *
	 * @param int    $x     Where.
	 * @param int    $y     Where.
	 * @param string $words The name.
	 * @return string
	 */
	private static function name( int $x, int $y, string $words ): string {
		return '<rect x="' . $x . '" y="' . $y . '" width="' . self::wide( $words, 6.1, 12 ) . '" height="17" rx="2" fill="#1e1e1e"/><text x="' . ( $x + 6 ) . '" y="' . ( $y + 12 ) . '" font-size="10" font-weight="600" fill="#fff">' . esc_html( $words ) . '</text>';
	}

	/**
	 * How wide a box is that holds some words in the monospaced type. A character of two columns counts as two.
	 *
	 * @param string $words  The words.
	 * @param float  $letter How wide one character is.
	 * @param int    $around The room around them.
	 * @return int
	 */
	private static function wide( string $words, float $letter, int $around ): int {
		return (int) round( $letter * mb_strwidth( $words, 'UTF-8' ) + $around );
	}

	/**
	 * A city's name for a label, '' for one that is too long.
	 *
	 * @param string $city The city.
	 * @return string
	 */
	private static function city_name( string $city ): string {
		return mb_strlen( $city, 'UTF-8' ) <= self::NAME ? $city : '';
	}

	/**
	 * A number as SVG writes it, whatever the site's language does to a decimal point.
	 *
	 * @param float $number The number.
	 * @return string
	 */
	private static function number( float $number ): string {
		return rtrim( rtrim( sprintf( '%.2F', $number ), '0' ), '.' );
	}
}
