<?php
/**
 * The Events page of the Student Report Card while the events of the WordPress community are on it: a tab for each view
 * (coming up, near the school, in its country, WordCamps, online, and the program's own), and in each one the next event
 * large beside a picture, with the others under it as tickets. Under the events near the school stand the WordPress groups
 * that meet there.
 *
 * Nothing here asks anything outside the site, and nothing is kept about who looked or pressed: the lists are the ones
 * `WPCPM_Community_Events` and `WPCPM_Community_Groups` read, a tab is an address, and a button that leaves is a plain link
 * to the event's own page, where the student signs up.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the page for one student and whoever reads it.
 */
final class WPCPM_Community_Events_View {

	/** The page's style sheet. */
	const STYLE = 'wpcpm-community-events';

	/** How many tickets a view shows, and how many more each press of Show more adds. */
	const ROWS = 20;

	/** How many tickets the first view opens with: a look at what is near, then Show more. */
	const FIRST = 6;

	/** The argument that says how many to show. */
	const ARG = 'wpcpm_events';

	/** The argument that says which view, and the views; the first needs none. */
	const WHERE     = 'wpcpm_where';
	const SOON      = 'soon';
	const NEAR      = 'near';
	const COUNTRY   = 'country';
	const WORDCAMPS = 'wordcamps';
	const ONLINE    = 'online';
	const PROGRAM   = 'program';

	/** The section of the WordPress groups: its anchor. */
	const GROUPS = 'wpcpm-groups';

	/** The start of a ticket's anchor; its number follows. */
	const ROW = 'wpcpm-community-';

	/** The longest title set in the large type, in characters. */
	const SHORT = 60;

	/** The countries whose English name takes an article in a sentence. */
	const WITH_ARTICLE = array( 'AE', 'BS', 'CD', 'CF', 'CG', 'CZ', 'DO', 'GB', 'GM', 'KM', 'MH', 'MV', 'NL', 'PH', 'SB', 'US' );

	/**
	 * Whose card it is.
	 *
	 * @var int
	 */
	private $student;

	/**
	 * Whether the reader is the student.
	 *
	 * @var bool
	 */
	private $own;

	/**
	 * The student's clock.
	 *
	 * @var DateTimeZone
	 */
	private $zone;

	/**
	 * Unix time, the same for the whole page.
	 *
	 * @var int
	 */
	private $now;

	/**
	 * Where the school is, as `WPCPM_Community_Events_List::where_of()` has it.
	 *
	 * @var array
	 */
	private $where;

	/**
	 * The view that is open.
	 *
	 * @var string
	 */
	private $view = self::SOON;

	/**
	 * Whether somebody sees the events on a student's card: the student while they are on the program, and an Administrator
	 * who opens that student's card.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return bool
	 */
	public static function shows( WP_User $student, WP_User $viewer, bool $can_manage ): bool {
		return WPCPM_Community_Events::on()
			&& ( $can_manage || (int) $student->ID === (int) $viewer->ID )
			&& WPCPM_Sponsor_Tools::is_current_student( $student );
	}

	/**
	 * The sentence under the page's title, for a page that has these events.
	 *
	 * @return string
	 */
	public static function lede(): string {
		return __( 'Meetups, WordCamps and online events of the WordPress community.', 'wpcredits-program-manager' );
	}

	/**
	 * What leads to the view of the program's own events, for `WPCPM_Students_Dashboard::view_url()`: a press on one of them
	 * comes back to it. Nothing while the events of the community are off, when those are the whole page.
	 *
	 * @return array<string, string>
	 */
	public static function program_args(): array {
		return WPCPM_Community_Events::on() ? array( self::WHERE => self::PROGRAM ) : array();
	}

	/**
	 * The Events page under its head.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return string Escaped markup, '' for whoever does not see these events.
	 */
	public static function page( WP_User $student, WP_User $viewer, bool $can_manage ): string {
		if ( ! self::shows( $student, $viewer, $can_manage ) ) {
			return '';
		}

		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/events.css', array(), WPCPM_VERSION );
		}
		wp_enqueue_style( self::STYLE );

		return ( new self( $student, $viewer ) )->draw( $viewer );
	}

	/**
	 * What every part of the page needs to know.
	 *
	 * @param WP_User $student Whose card it is.
	 * @param WP_User $viewer  Who reads it.
	 */
	private function __construct( WP_User $student, WP_User $viewer ) {
		$this->student = (int) $student->ID;
		$this->own     = $this->student === (int) $viewer->ID;
		$this->zone    = WPCPM_Mentor_Availability::viewer_timezone( $this->student );
		$this->now     = WPCPM_Community_Events::now();
		$this->where   = WPCPM_Community_Events_List::where_of( $this->student );
	}

	/**
	 * The whole page: the answer to a press, the tabs, and the view that is open.
	 *
	 * @param WP_User $viewer Who reads it.
	 * @return string Escaped markup.
	 */
	private function draw( WP_User $viewer ): string {
		$asked   = WPCPM_Request::key( self::WHERE );
		$program = array(
			'message' => '',
			'events'  => array(),
		);

		// A press acts as whoever presses it, so the program's own are on nobody else's page.
		if ( $this->own ) {
			$program = WPCPM_Sponsor_Event_List::handed( $viewer, WPCPM_Sponsor_Event_List::BACK_STUDENT, self::PROGRAM === $asked );
		}

		$lists    = WPCPM_Community_Events::lists();
		$sections = WPCPM_Community_Events_List::sections( $lists, WPCPM_Community_Events::camps(), $this->where, $this->now );
		$offered  = array_map( array( __CLASS__, 'as_event' ), $program['events'] );
		$events   = array(
			self::SOON      => $this->soon( $sections, $offered ),
			self::NEAR      => $sections['near'],
			self::COUNTRY   => $sections['country'],
			self::WORDCAMPS => self::flagship_first( $sections['camps'] ),
			self::ONLINE    => $sections['online'],
			self::PROGRAM   => $offered,
		);
		$read     = isset( $lists[ $this->where['code'] ] );
		$tabs     = $this->tabs( $events, $read );

		$this->view = isset( $tabs[ $asked ] ) ? $asked : self::SOON;

		$shown  = $events[ $this->view ];
		$large  = self::SOON === $this->view ? null : array_shift( $shown );
		$groups = $this->groups( isset( $tabs[ self::NEAR ] ) );
		$lost   = self::SOON !== $this->view && null === $large && ! $read;

		if ( self::SOON === $this->view ) {
			$top = $this->welcome();
		} elseif ( null !== $large ) {
			$top = $this->next( $large, $shown );
		} elseif ( $lost ) {
			/* translators: %s: a city. */
			$top = WPCPM_UI::list_empty( sprintf( __( 'The events near %s are not here right now. The Owl looks again twice a day.', 'wpcredits-program-manager' ), $this->where['city'] ) );
		} else {
			$top = $this->nothing_near( count( $sections['online'] ), '' !== $groups );
		}

		$out = $program['message'] . $this->nav( $tabs ) . $top . $this->tickets( $shown, null === $large ? 0 : 1 );

		if ( self::SOON === $this->view && array() === array_merge( ...array_values( $sections ) ) ) {
			$out .= self::empty_line( array() !== $lists );
		}

		if ( array() !== $events[ self::SOON ] && ! $lost ) {
			$out .= $this->note( null === $large ? $shown : $events[ $this->view ] );
		}

		return '<div class="wpcpm-community" id="' . esc_attr( WPCPM_Sponsor_Event_List::ANCHOR ) . '">' . $out . $groups . '</div>';
	}

	/*
	 * --------------------------------------------------------------------
	 * Which events, and in which view
	 * --------------------------------------------------------------------
	 */

	/**
	 * An event of the program's own in the shape the others have.
	 *
	 * @param array $program One of the events `WPCPM_Sponsor_Event_List::handed()` gives.
	 * @return array
	 */
	private static function as_event( array $program ): array {
		return array(
			'title'   => $program['title'],
			'url'     => '',
			'start'   => $program['start'],
			'end'     => $program['end'],
			'days'    => array(),
			'online'  => true,
			'program' => $program,
		);
	}

	/**
	 * The events of every kind, each once, the soonest first. One that is near the school says so.
	 *
	 * @param array   $sections `WPCPM_Community_Events_List::sections()`.
	 * @param array[] $offered  The program's own, as `as_event()` has them.
	 * @return array[]
	 */
	private function soon( array $sections, array $offered ): array {
		$events = $offered;

		foreach ( $sections as $name => $held ) {
			foreach ( $held as $event ) {
				// A WordCamp can be in two of them, and the first says more.
				$events += array( $event['url'] . '|' . $event['start'] => $event + array( 'near' => 'near' === $name ) );
			}
		}

		return WPCPM_Community_Events_List::in_order( array_values( $events ), $this->now );
	}

	/**
	 * The WordCamps with the next flagship first, the others by date.
	 *
	 * @param array[] $camps The WordCamps, the soonest first.
	 * @return array[]
	 */
	private static function flagship_first( array $camps ): array {
		foreach ( $camps as $at => $camp ) {
			if ( 'flagship' === WPCPM_Community_Events::camp_of( $camp ) ) {
				unset( $camps[ $at ] );

				return array_merge( array( $camp ), $camps );
			}
		}

		return $camps;
	}

	/**
	 * The views there are, by their names. One that holds nothing is left out, but for the one near the school: it says that
	 * nothing is near. It says so only when that is known, when the city has a place on the map and its country was read.
	 * While its country's list is not there, that view stands for the WordPress groups, without a number.
	 *
	 * @param array<string, array[]> $events The events of each view.
	 * @param bool                   $read   Whether the list of the school's country is there.
	 * @return array<string, array{label: string, count: int|null}>
	 */
	private function tabs( array $events, bool $read ): array {
		$labels = array(
			self::SOON      => __( 'Coming up', 'wpcredits-program-manager' ),
			/* translators: %s: a city. */
			self::NEAR      => sprintf( __( 'Near %s', 'wpcredits-program-manager' ), $this->where['city'] ),
			/* translators: %s: a country, as it stands in a sentence. */
			self::COUNTRY   => sprintf( __( 'In %s', 'wpcredits-program-manager' ), self::in_words( $this->where['code'], $this->where['country'] ) ),
			self::WORDCAMPS => __( 'WordCamps', 'wpcredits-program-manager' ),
			self::ONLINE    => __( 'Online', 'wpcredits-program-manager' ),
			self::PROGRAM   => __( 'Program', 'wpcredits-program-manager' ),
		);
		$tabs   = array();

		foreach ( $labels as $view => $label ) {
			$none = array() === $events[ $view ];

			if ( ! $none || self::SOON === $view || ( self::NEAR === $view && null !== $this->where['lat'] && ( $read || array() !== $this->found()['groups'] ) ) ) {
				$tabs[ $view ] = array(
					'label' => $label,
					'count' => self::SOON === $view || ( $none && ! $read ) ? null : count( $events[ $view ] ),
				);
			}
		}

		return $tabs;
	}

	/**
	 * The tabs, each a link.
	 *
	 * @param array<string, array{label: string, count: int|null}> $tabs The views there are.
	 * @return string Escaped markup, '' for one alone.
	 */
	private function nav( array $tabs ): string {
		$items = array();

		foreach ( $tabs as $view => $tab ) {
			$items[] = $tab + array(
				'href'    => $this->address( $view ),
				'current' => $view === $this->view,
			);
		}

		return WPCPM_UI::pages(
			array(
				'label' => __( 'Which events', 'wpcredits-program-manager' ),
				'items' => $items,
			)
		);
	}

	/**
	 * A view's address on this card.
	 *
	 * @param string $view One of the views.
	 * @param int    $most How many tickets, 0 for the first twenty.
	 * @return string
	 */
	private function address( string $view, int $most = 0 ): string {
		return WPCPM_Students_Dashboard::view_url(
			WPCPM_Students_Dashboard::VIEW_EVENTS,
			WPCPM_Students_Dashboard::managed_student( $this->student ),
			( self::SOON === $view ? array() : array( self::WHERE => $view ) ) + ( 0 === $most ? array() : array( self::ARG => $most ) )
		);
	}

	/*
	 * --------------------------------------------------------------------
	 * The top of a view
	 * --------------------------------------------------------------------
	 */

	/**
	 * The top of every view: the words, and the picture beside them.
	 *
	 * @param string $title   The heading, escaped.
	 * @param string $stroke  What stands on the brush stroke under it.
	 * @param string $when    The bold line, escaped; '' for none.
	 * @param string $where   The line under it, escaped; '' for none.
	 * @param string $go      What one can press, escaped; '' for nothing.
	 * @param string $picture `WPCPM_Community_Events_Art::scene()`.
	 * @param bool   $long    Whether the heading is a long one.
	 * @return string Escaped markup.
	 */
	private static function top( string $title, string $stroke, string $when, string $where, string $go, string $picture, bool $long = false ): string {
		return '<section class="wpcpm-next"><div class="wpcpm-next__words"><h3 class="wpcpm-next__title' . ( $long ? ' wpcpm-next__title--long' : '' ) . '">' . $title . '<br><span class="wpcpm-next__stroke">' . esc_html( $stroke ) . '</span></h3>'
			. ( '' === $when ? '' : '<p class="wpcpm-next__when">' . $when . '</p>' )
			. ( '' === $where ? '' : '<p class="wpcpm-next__where">' . $where . '</p>' )
			. $go . '</div><div class="wpcpm-next__picture">' . $picture . '</div></section>';
	}

	/**
	 * What one can press at the top of a view.
	 *
	 * @param string $buttons Escaped markup.
	 * @return string Escaped markup, '' for nothing.
	 */
	private static function go( string $buttons ): string {
		return '' === $buttons ? '' : '<div class="wpcpm-next__go">' . $buttons . '</div>';
	}

	/**
	 * The top of the first view: no single event, but what they are for.
	 *
	 * @return string Escaped markup.
	 */
	private function welcome(): string {
		return self::top(
			esc_html__( 'Meet the people who make WordPress.', 'wpcredits-program-manager' ),
			__( 'Say hi.', 'wpcredits-program-manager' ),
			$this->own ? esc_html__( 'Near your school, at a WordCamp, or from your sofa', 'wpcredits-program-manager' ) : esc_html__( 'Near the school, at a WordCamp, or from a sofa', 'wpcredits-program-manager' ),
			esc_html__( 'First time? Everybody there was new once.', 'wpcredits-program-manager' ),
			'',
			WPCPM_Community_Events_Art::scene( 'hands', array() )
		);
	}

	/**
	 * The top of the view near the school while nothing is: what there is instead.
	 *
	 * @param int  $online How many events are online.
	 * @param bool $groups Whether WordPress groups stand under it.
	 * @return string Escaped markup.
	 */
	private function nothing_near( int $online, bool $groups ): string {
		$buttons = 0 === $online ? '' : WPCPM_UI::button(
			array(
				'label' => __( 'See what is online', 'wpcredits-program-manager' ),
				'href'  => $this->address( self::ONLINE ),
				'side'  => 'front',
			)
		);

		// One button, one meaning: to groups one can join. Those on this page are near the school or in its country, so they
		// come before the groups' page.
		$buttons .= WPCPM_UI::button(
			array(
				'label' => __( 'Find a WordPress group', 'wpcredits-program-manager' ),
				'kind'  => 0 === $online ? 'primary' : 'secondary',
				'side'  => 'front',
			) + ( $groups ? array( 'href' => '#' . self::GROUPS ) : array(
				'href'    => WPCPM_Community_Events::GROUPS,
				'rel'     => 'noopener noreferrer',
				'target'  => '_blank',
				'context' => __( '(opens in a new tab)', 'wpcredits-program-manager' ),
			) )
		);

		return self::top(
			/* translators: %s: a city. "Yet." follows on a line of its own. */
			sprintf( esc_html__( 'Nothing near %s.', 'wpcredits-program-manager' ), self::theirs( $this->where['city'] ) ),
			__( 'Yet.', 'wpcredits-program-manager' ),
			esc_html__( 'The Owl looks twice a day.', 'wpcredits-program-manager' ),
			/* translators: %s: how many events are online, 1 or more. */
			0 === $online ? '' : sprintf( esc_html( _n( 'Meanwhile, %s event is online.', 'Meanwhile, %s events are online.', $online, 'wpcredits-program-manager' ) ), esc_html( number_format_i18n( $online ) ) ),
			self::go( $buttons ),
			WPCPM_Community_Events_Art::scene( 'hill', array() )
		);
	}

	/**
	 * The top of the other views: the event that is next.
	 *
	 * @param array   $event  The event.
	 * @param array[] $others The view's others, the soonest first.
	 * @return string Escaped markup.
	 */
	private function next( array $event, array $others ): string {
		// A title that ends by itself, as a question does, gets no full stop.
		/* translators: %s: an event's title, as a heading over its time. Only the full stop is for you. */
		$title = 1 === preg_match( '/[.!?\x{2026}\x{3002}\x{ff01}\x{ff1f}\x{061f}]$/u', $event['title'] ) ? $event['title'] : sprintf( __( '%s.', 'wpcredits-program-manager' ), $event['title'] );
		$when  = esc_html( WPCPM_Community_Events_When::line( $event, $this->zone, $this->now ) );

		if ( array() !== $event['days'] && ! $event['online'] && '' !== $event['place'] ) {
			$when = self::listed( $when, self::theirs( $this->place_of( $event ) ) );
		}

		return self::top(
			self::theirs( $title ),
			WPCPM_Community_Events_When::left( $event, $this->zone, $this->now ),
			$when,
			isset( $event['program'] ) ? esc_html( self::offer( $event['program'] ) ) : $this->whose( $event ),
			isset( $event['program'] ) ? $event['program']['description'] . self::go( self::presses( $event['program'] ) ) : self::go( $this->button( $event, '' ) ),
			$this->picture( $event, $others ),
			mb_strlen( $title, 'UTF-8' ) > self::SHORT
		);
	}

	/**
	 * Who holds an event, for the line under its time.
	 *
	 * @param array $event An event of the community.
	 * @return string Escaped markup, '' when there is nothing to say.
	 */
	private function whose( array $event ): string {
		$camp = WPCPM_Community_Events::camp_of( $event );

		if ( '' !== $camp ) {
			return 'flagship' === $camp
				? esc_html__( 'A flagship event: the biggest kind of WordCamp', 'wpcredits-program-manager' )
				: esc_html__( 'A WordCamp: a conference the community runs itself', 'wpcredits-program-manager' );
		}

		if ( $event['online'] && '' === $event['country'] ) {
			return esc_html__( 'Online', 'wpcredits-program-manager' );
		}

		if ( $event['online'] ) {
			/* translators: %s: a country, as it stands in a sentence. */
			return sprintf( esc_html__( 'Online, with a group in %s', 'wpcredits-program-manager' ), esc_html( self::country_of( $event ) ) );
		}

		$place = self::theirs( $this->place_of( $event ) );

		if ( WPCPM_Community_Events::ON_PAGE === $event['service'] || '' === $place ) {
			/* translators: %s: the name of a WordPress group. */
			return '' === $event['group'] ? ( array() === $event['days'] ? $place : '' ) : sprintf( esc_html__( 'With %s', 'wpcredits-program-manager' ), self::theirs( $event['group'] ) );
		}

		if ( self::COUNTRY === $this->view ) {
			/* translators: %s: a city. */
			return sprintf( esc_html__( '%s, with the WordPress group there', 'wpcredits-program-manager' ), $place );
		}

		/* translators: %s: a city. */
		return sprintf( esc_html__( 'With the WordPress group of %s', 'wpcredits-program-manager' ), $place );
	}

	/**
	 * The picture of a view whose next event is known.
	 *
	 * @param array   $event  That event.
	 * @param array[] $others The view's others.
	 * @return string Escaped markup.
	 */
	private function picture( array $event, array $others ): string {
		$you = $this->own ? _x( 'You', 'word in a picture', 'wpcredits-program-manager' ) : _x( 'Student', 'word in a picture', 'wpcredits-program-manager' );

		if ( self::PROGRAM === $this->view ) {
			return WPCPM_Community_Events_Art::scene( 'stage', array() );
		}

		if ( self::ONLINE === $this->view ) {
			return WPCPM_Community_Events_Art::scene( 'laptop', array( 'from' => $you ) );
		}

		$labels = array( 'to' => $event['online'] ? '' : self::city_of( $event ) );

		if ( self::WORDCAMPS === $this->view ) {
			return WPCPM_Community_Events_Art::scene( 'globe', array( 'from' => $you ) + $labels );
		}

		if ( self::NEAR === $this->view ) {
			return WPCPM_Community_Events_Art::scene( 'city', $labels );
		}

		$cities = array_diff( array_map( array( __CLASS__, 'city_of' ), $others ), array( '', $labels['to'] ) );

		return WPCPM_Community_Events_Art::scene( 'land', array( 'from' => (string) reset( $cities ) ) + $labels );
	}

	/*
	 * --------------------------------------------------------------------
	 * The tickets
	 * --------------------------------------------------------------------
	 */

	/**
	 * The tickets, twenty (six on the first view) or as many as the address asks for, and the way to more.
	 *
	 * @param array[] $events The events, in the view's order.
	 * @param int     $above  How many stand above them.
	 * @return string Escaped markup, '' for none.
	 */
	private function tickets( array $events, int $above ): string {
		$asked = min( WPCPM_Community_Events::NUMBER * 100, WPCPM_Request::id( self::ARG ) );
		$most  = self::SOON === $this->view && $asked <= self::FIRST ? self::FIRST : max( 1, (int) ceil( $asked / self::ROWS ) ) * self::ROWS;
		$out   = '';

		foreach ( array_slice( $events, 0, $most ) as $at => $event ) {
			$out .= $this->ticket( $event, $at + 1 );
		}

		if ( '' === $out ) {
			return '';
		}

		// A list without its marks is no list to VoiceOver unless it says so.
		return '<ul class="wpcpm-tickets" role="list">' . $out . '</ul>' . ( count( $events ) > $most ? $this->more( $most, $above, count( $events ) + $above ) : '' );
	}

	/**
	 * One event as a ticket: the day on its stub, then its title, when and where, and where one signs up.
	 *
	 * @param array $event  The event.
	 * @param int   $number Which ticket it is, counted from 1.
	 * @return string Escaped markup.
	 */
	private function ticket( array $event, int $number ): string {
		$stub = WPCPM_Community_Events_When::stub( $event, $this->zone, $this->now );
		$own  = $event['program'] ?? null;
		$camp = null === $own ? WPCPM_Community_Events::camp_of( $event ) : '';
		$kind = '' !== $camp ? 'camp' : ( null === $own && $event['online'] ? 'online' : 'meet' );

		if ( null === $own ) {
			$go = $this->button( $event, 'wpcpm-ticket__link' ) . ( $this->own && WPCPM_Community_Events::ON_MEETUP === $event['service'] ? ' <span>' . esc_html__( 'Account needed', 'wpcredits-program-manager' ) . '</span>' : '' );
		} else {
			$go = self::PROGRAM === $this->view ? self::presses( $own ) : self::first_press( $own );
		}

		return '<li class="wpcpm-ticket' . ( '' === $camp ? '' : ' wpcpm-ticket--' . $camp ) . '" id="' . esc_attr( self::ROW . $number ) . '">'
			. '<time class="wpcpm-ticket__day" datetime="' . esc_attr( $stub['at'] ) . '"><span>' . esc_html( $stub['weekday'] ) . '</span> <b>' . esc_html( $stub['day'] ) . '</b> <span>' . esc_html( $stub['month'] ) . '</span></time>'
			. '<div class="wpcpm-ticket__words"><h4 class="wpcpm-ticket__title">' . self::theirs( $event['title'] ) . '</h4>'
			. '<p class="wpcpm-ticket__line"><span>' . $this->line( $event ) . '</span>' . $this->tags( $event, $camp ) . '</p>'
			. ( null !== $own && self::PROGRAM === $this->view ? $own['description'] : '' )
			. ( '' === $go ? '' : '<div class="wpcpm-ticket__go">' . $go . '</div>' ) . '</div>'
			. WPCPM_Community_Events_Art::icon( $kind, $event['title'] ) . '</li>';
	}

	/**
	 * A ticket's line: when, and where.
	 *
	 * @param array $event The event.
	 * @return string Escaped markup.
	 */
	private function line( array $event ): string {
		$when = esc_html( WPCPM_Community_Events_When::short( $event, $this->zone, $this->now ) );

		if ( isset( $event['program'] ) && self::PROGRAM === $this->view ) {
			/* translators: 1: a time, as "4:00 pm", 2: where and how many places, as "online. 12 places left." */
			return sprintf( esc_html__( '%1$s, %2$s', 'wpcredits-program-manager' ), $when, esc_html( self::offer( $event['program'], true ) ) );
		}

		if ( ! $event['online'] ) {
			return self::listed( $when, self::theirs( $this->place_of( $event ) ) );
		}

		if ( self::ONLINE === $this->view && '' !== $event['country'] ) {
			/* translators: %s: a country, as it stands in a sentence. Follows a time, as "9:00 pm, a group in India". */
			return self::listed( $when, sprintf( esc_html__( 'a group in %s', 'wpcredits-program-manager' ), esc_html( self::country_of( $event ) ) ) );
		}

		return self::listed( $when, esc_html_x( 'online', 'after a time, as "9:00 pm, online"', 'wpcredits-program-manager' ) );
	}

	/**
	 * What a student should see at once: on the first view that an event is today or tomorrow, near the school, or the
	 * program's own; among the WordCamps, which ones are flagships.
	 *
	 * @param array  $event The event.
	 * @param string $camp  `WPCPM_Community_Events::camp_of()`.
	 * @return string Escaped markup.
	 */
	private function tags( array $event, string $camp ): string {
		$tags = array();

		if ( self::WORDCAMPS === $this->view && 'flagship' === $camp ) {
			$tags[] = __( 'Flagship', 'wpcredits-program-manager' );
		}

		if ( self::SOON === $this->view ) {
			$days   = array( __( 'Today', 'wpcredits-program-manager' ), __( 'Tomorrow', 'wpcredits-program-manager' ) );
			$tags[] = $days[ WPCPM_Community_Events_When::ahead( $event, $this->zone, $this->now ) ] ?? '';
			$tags[] = empty( $event['near'] ) ? '' : ( $this->own ? __( 'Near you', 'wpcredits-program-manager' ) : __( 'Near the school', 'wpcredits-program-manager' ) );
			$tags[] = isset( $event['program'] ) ? __( 'Program', 'wpcredits-program-manager' ) : '';
		}

		$out = '';
		foreach ( array_filter( $tags ) as $words ) {
			$out .= ' ' . WPCPM_UI::tag( $words, 'blue' );
		}

		return $out;
	}

	/**
	 * The button that shows twenty more, a link that lands on the first of them, and how many are on the page.
	 *
	 * @param int $tickets How many tickets are shown.
	 * @param int $above   How many events stand above them.
	 * @param int $total   How many events the view has.
	 * @return string Escaped markup.
	 */
	private function more( int $tickets, int $above, int $total ): string {
		return WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label'   => __( 'Show more', 'wpcredits-program-manager' ),
						'kind'    => 'secondary',
						'href'    => $this->address( $this->view, self::FIRST === $tickets ? self::ROWS : $tickets + self::ROWS ) . '#' . self::ROW . ( $tickets + 1 ),
						'context' => __( 'events', 'wpcredits-program-manager' ),
						'side'    => 'front',
					)
				),
			),
			/* translators: 1: how many events the page shows, 2: how many there are. */
			sprintf( __( '%1$s of %2$s events shown.', 'wpcredits-program-manager' ), number_format_i18n( $tickets + $above ), number_format_i18n( $total ) )
		);
	}

	/*
	 * --------------------------------------------------------------------
	 * The WordPress groups
	 * --------------------------------------------------------------------
	 */

	/**
	 * The WordPress groups for this school.
	 *
	 * @return array{near: bool, groups: array[]} `WPCPM_Community_Events_List::groups()`.
	 */
	private function found(): array {
		return WPCPM_Community_Events_List::groups( WPCPM_Community_Groups::groups(), $this->where, $this->now );
	}

	/**
	 * The WordPress groups near the school, or, when none is, those of its country, under the events near it. A school
	 * without that view, whose city has no place on the map, has them where the events around it are: in its country's.
	 *
	 * @param bool $near Whether there is a view near the school.
	 * @return string Escaped markup, '' on the other views and while there is no group to show.
	 */
	private function groups( bool $near ): string {
		if ( ( $near ? self::NEAR : self::COUNTRY ) !== $this->view ) {
			return '';
		}

		$found = $this->found();

		if ( array() === $found['groups'] ) {
			return '';
		}

		$title = $found['near']
			/* translators: %s: a city. The heading over WordPress groups, people who meet there. */
			? sprintf( esc_html__( 'Groups near %s', 'wpcredits-program-manager' ), self::theirs( $this->where['city'] ) )
			/* translators: %s: a country, as it stands in a sentence. The heading over WordPress groups, people who meet there. */
			: sprintf( esc_html__( 'Groups in %s', 'wpcredits-program-manager' ), esc_html( self::in_words( $this->where['code'], $this->where['country'] ) ) );

		return '<section class="wpcpm-groups" id="' . esc_attr( self::GROUPS ) . '" aria-labelledby="' . esc_attr( self::GROUPS ) . '-title"><h3 class="wpcpm-groups__title" id="' . esc_attr( self::GROUPS ) . '-title">' . $title . '</h3>'
			. '<p class="wpcpm-groups__what">' . esc_html__( 'A WordPress group is people from one area who meet to talk about WordPress, and anyone can join.', 'wpcredits-program-manager' ) . '</p>'
			. '<ul class="wpcpm-tickets" role="list">' . implode( '', array_map( array( $this, 'group' ), $found['groups'] ) ) . '</ul></section>';
	}

	/**
	 * One group as a ticket without a stub, for it has no day to come: its name, its city, the day it last met, and the way
	 * to its page.
	 *
	 * @param array $group A group, as kept.
	 * @return string Escaped markup.
	 */
	private function group( array $group ): string {
		$last  = esc_html( WPCPM_Community_Events_When::date( $group['last'], $this->now, false ) );
		$place = $group['city'];
		$label = WPCPM_Community_Events::ON_WORDPRESS === $group['service'] ? __( 'See the group on WordPress.org', 'wpcredits-program-manager' ) : __( 'See the group on Meetup.com', 'wpcredits-program-manager' );

		if ( '' !== $place && '' !== $group['country'] && $group['country'] !== $this->where['code'] ) {
			/* translators: 1: a city, 2: its country. */
			$place = sprintf( __( '%1$s, %2$s', 'wpcredits-program-manager' ), $place, WPCPM_Community_Events::name_of( $group['country'] ) );
		}

		$line = '' === $place
			/* translators: %s: a day, as "December 10". */
			? sprintf( esc_html__( 'Last met %s.', 'wpcredits-program-manager' ), $last )
			/* translators: 1: a city, 2: the day a group there last met, as "December 10". */
			: sprintf( esc_html__( '%1$s. Last met %2$s.', 'wpcredits-program-manager' ), self::theirs( $place ), $last );

		/* translators: %s: the name of a WordPress group. Read after the link's words, as "See the group on Meetup.com (Example group, opens in a new tab)". */
		$context = sprintf( __( '(%s, opens in a new tab)', 'wpcredits-program-manager' ), $group['name'] );

		return '<li class="wpcpm-ticket wpcpm-ticket--group"><div class="wpcpm-ticket__words"><h4 class="wpcpm-ticket__title">' . self::theirs( $group['name'] ) . '</h4>'
			. '<p class="wpcpm-ticket__line">' . $line . '</p>'
			. '<div class="wpcpm-ticket__go">' . self::link( 'wpcpm-ticket__link', $group['url'], $label, $context ) . '</div></div>'
			. WPCPM_Community_Events_Art::icon( 'meet', '' ) . '</li>';
	}

	/*
	 * --------------------------------------------------------------------
	 * What one can press
	 * --------------------------------------------------------------------
	 */

	/**
	 * A plain link that leaves the site, in a tab of its own.
	 *
	 * @param string $name    Its class.
	 * @param string $url     Where it goes.
	 * @param string $label   Its words.
	 * @param string $context What a screen reader reads after them.
	 * @return string Escaped markup.
	 */
	private static function link( string $name, string $url, string $label, string $context ): string {
		return '<a class="' . esc_attr( $name ) . '" href="' . esc_url( $url ) . '" rel="noopener noreferrer" target="_blank">' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span></a>';
	}

	/**
	 * An event's one button, a link to its own page. An Administrator's signs nobody up, so its words do not say so.
	 *
	 * @param array  $event An event of the community.
	 * @param string $name  A ticket's class for a plain link, or '' for the button at the top.
	 * @return string Escaped markup.
	 */
	private function button( array $event, string $name ): string {
		$label = __( 'See the event page', 'wpcredits-program-manager' );

		if ( $this->own && WPCPM_Community_Events::ON_WORDPRESS === $event['service'] ) {
			$label = __( 'Sign up on WordPress.org', 'wpcredits-program-manager' );
		} elseif ( $this->own && WPCPM_Community_Events::ON_MEETUP === $event['service'] ) {
			$label = __( 'Sign up on Meetup.com', 'wpcredits-program-manager' );
		}

		/* translators: %s: an event's title. Read after the button's words, as "Sign up on WordPress.org for Example evening (opens in a new tab)". */
		$context = sprintf( __( 'for %s (opens in a new tab)', 'wpcredits-program-manager' ), $event['title'] );

		if ( '' !== $name ) {
			return self::link( $name, $event['url'], $label, $context );
		}

		return WPCPM_UI::button(
			array(
				'label'   => $label,
				'href'    => $event['url'],
				'rel'     => 'noopener noreferrer',
				'target'  => '_blank',
				'context' => $context,
				'side'    => 'front',
			)
		);
	}

	/**
	 * Everything one can press on an event of the program's own: Join, or the call and the way out.
	 *
	 * @param array $program One of the events `WPCPM_Sponsor_Event_List::handed()` gives.
	 * @return string Escaped markup, '' for nothing.
	 */
	private static function presses( array $program ): string {
		return ( $program['joined'] ? '<span>' . esc_html__( 'You are on it.', 'wpcredits-program-manager' ) . '</span> ' : '' ) . $program['join'] . $program['call'] . $program['leave'];
	}

	/**
	 * The first thing to press on such an event, for a ticket among the others: Join or the call; without either, why.
	 *
	 * @param array $program One of the events `WPCPM_Sponsor_Event_List::handed()` gives.
	 * @return string Escaped markup.
	 */
	private static function first_press( array $program ): string {
		$press = $program['join'] . $program['call'];

		return '' !== $press ? $press : '<span>' . ( $program['joined'] ? esc_html__( 'You are on it.', 'wpcredits-program-manager' ) : esc_html( $program['places'] ) ) . '</span>';
	}

	/*
	 * --------------------------------------------------------------------
	 * The words
	 * --------------------------------------------------------------------
	 */

	/**
	 * Where an event of the program's own is, whose it is when it is a sponsor's, and how many places it has.
	 *
	 * @param array $program One of the events `WPCPM_Sponsor_Event_List::handed()` gives.
	 * @param bool  $after   Whether the words follow others in a line.
	 * @return string Plain text.
	 */
	private static function offer( array $program, bool $after = false ): string {
		if ( '' === $program['host'] ) {
			/* translators: %s: how many places are left on an event, as "12 places left". */
			$words = __( 'Online. %s.', 'wpcredits-program-manager' );

			if ( $after ) {
				/* translators: %s: how many places are left on an event, as "12 places left". Follows a time, as "4:00 pm, online. 12 places left." */
				$words = __( 'online. %s.', 'wpcredits-program-manager' );
			}

			return sprintf( $words, $program['places'] );
		}

		/* translators: 1: a company, 2: how many places are left on its event, as "12 places left". */
		$words = __( 'Online with %1$s. %2$s.', 'wpcredits-program-manager' );

		if ( $after ) {
			/* translators: 1: a company, 2: how many places are left on its event, as "12 places left". Follows a time. */
			$words = __( 'online with %1$s. %2$s.', 'wpcredits-program-manager' );
		}

		return sprintf( $words, $program['host'], $program['places'] );
	}

	/**
	 * The line of a first view without an event of the community, and the way to every WordPress group.
	 *
	 * @param bool $read Whether there is a list at all.
	 * @return string Escaped markup.
	 */
	private static function empty_line( bool $read ): string {
		return WPCPM_UI::list_empty(
			$read ? __( 'No event is on the list yet.', 'wpcredits-program-manager' ) : __( 'The list of events is not here right now. The Owl looks again twice a day.', 'wpcredits-program-manager' ),
			array(
				'label' => __( 'Find a WordPress group', 'wpcredits-program-manager' ),
				'href'  => WPCPM_Community_Events::GROUPS,
			)
		);
	}

	/**
	 * The line under the tickets: whose clock the times are on, what to do before going, and, on a track whose report asks
	 * for an event, where its link goes.
	 *
	 * @param array[] $events The events of the view.
	 * @return string Escaped markup, '' for nothing to say.
	 */
	private function note( array $events ): string {
		$says = array();

		// The days of a WordCamp are those of its place: with nothing but them there is no clock to name.
		if ( in_array( array(), array_column( $events, 'days' ), true ) ) {
			$says[] = esc_html( $this->clock() );
		}

		// Only an event of the community has a page of its own.
		$pages = count( $events ) > count( array_column( $events, 'program' ) );

		if ( $pages && ! $this->own ) {
			$says[] = esc_html__( 'The student has a button to sign up. Yours opens the event\'s page.', 'wpcredits-program-manager' );
		} elseif ( $this->own && ( $pages || array() === $events ) ) {
			if ( $pages ) {
				$says[] = esc_html__( 'Check the event page before you go.', 'wpcredits-program-manager' );
			}

			$report = WPCPM_Student_Report_Form::asks_for_event( $this->student ) ? WPCPM_Students_Dashboard::view_card_url( 'report-form' ) : '';

			if ( '' !== $report ) {
				$says[] = sprintf(
					/* translators: %s: a link with the words "Paste its link in your report". */
					esc_html__( 'Been to one? %s.', 'wpcredits-program-manager' ),
					'<a href="' . esc_url( $report ) . '">' . esc_html__( 'Paste its link in your report', 'wpcredits-program-manager' ) . '</a>'
				);
			}
		}

		return array() === $says ? '' : '<p class="wpcpm-community__note">' . implode( ' ', $says ) . '</p>';
	}

	/**
	 * Whose clock the times are on. Nobody who never saved a time zone is told that it is theirs.
	 *
	 * @return string
	 */
	private function clock(): string {
		if ( WPCPM_Mentor_Availability::has_timezone( $this->student ) ) {
			return WPCPM_Mentor_Availability::zone_sentence( $this->student, $this->own ? 'own' : 'student' );
		}

		/* translators: %s: the time zone's name, e.g. America / New York. */
		return sprintf( __( 'Times are in %s time.', 'wpcredits-program-manager' ), WPCPM_Mentor_Availability::zone_label( $this->zone->getName() ) );
	}

	/**
	 * When and where as one line. Where a place is not known the line ends after the time.
	 *
	 * @param string $when  Escaped markup.
	 * @param string $where Escaped markup, or ''.
	 * @return string Escaped markup.
	 */
	private static function listed( string $when, string $where ): string {
		/* translators: 1: when an event is, as "8:00 pm" or "Two days", 2: where, a city or "online". */
		return '' === $where ? $when : sprintf( esc_html__( '%1$s, %2$s', 'wpcredits-program-manager' ), $when, $where );
	}

	/**
	 * Where an event is: its city, with the country only when that is not the school's.
	 *
	 * @param array $event An event of the community.
	 * @return string
	 */
	private function place_of( array $event ): string {
		$comma = strrpos( $event['place'], ',' );

		return false !== $comma && '' !== $this->where['code'] && $event['country'] === $this->where['code'] ? trim( substr( $event['place'], 0, $comma ) ) : $event['place'];
	}

	/**
	 * An event's city alone, for a picture.
	 *
	 * @param array $event An event of the community.
	 * @return string
	 */
	private static function city_of( array $event ): string {
		return trim( explode( ',', $event['place'] )[0] );
	}

	/**
	 * The country an event's group is in, as it stands in a sentence.
	 *
	 * @param array $event An event of the community.
	 * @return string
	 */
	private static function country_of( array $event ): string {
		return self::in_words( $event['country'], WPCPM_Community_Events::name_of( $event['country'] ) );
	}

	/**
	 * A country as it stands in a sentence: "the United States", "Poland".
	 *
	 * @param string $code Its code.
	 * @param string $name Its name.
	 * @return string
	 */
	private static function in_words( string $code, string $name ): string {
		/* translators: %s: a country whose English name takes an article, such as United States. Leave the article out where your language has none. */
		return in_array( $code, self::WITH_ARTICLE, true ) ? sprintf( _x( 'the %s', 'country in a sentence', 'wpcredits-program-manager' ), $name ) : $name;
	}

	/**
	 * Words of somebody outside the program, which may run the other way than the page.
	 *
	 * @param string $words The words.
	 * @return string Escaped markup, or ''.
	 */
	private static function theirs( string $words ): string {
		return '' === $words ? '' : '<bdi>' . esc_html( $words ) . '</bdi>';
	}
}
