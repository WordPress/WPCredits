<?php
/**
 * What the Help Center holds for one account.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Help Center's contents for a signed-in account, worked out on the server: the account's own guide, whether it
 * may use the AI Mentor or ask Need help?, the card with its next step, the Recommended guides, the More resources and
 * the More menu. Nothing here prints; `WPCPM_Help_Center` draws it (design of 14 December 2026, The panel).
 */
class WPCPM_Help_Center_Content {

	/**
	 * The Recommended guides of the Student, Mentor, Institution and Sponsor guides, in order: each is a heading of the guide,
	 * by its own words, wherever it stands in the guide ("Your tasks > Book a call with your mentor" is found as "Book a
	 * call with your mentor"). A heading the guide index no longer has is left out, and bin/test-help-center.php checks
	 * every one against the guides as they are built, so a rewritten guide cannot empty the list unseen. A guide with
	 * no list, the Administrator guide, gives its first top-level sections, then its next sections while there are
	 * fewer than five.
	 */
	const RECOMMENDED = array(
		'student'     => array(
			'Start here',
			'Book a call with your mentor',
			'Send your feedback forms',
			'Take a place in a group session',
			'Correct your details',
		),
		'mentor'      => array(
			'Start here',
			'Set your availability',
			'Cancel or move a call',
			'Plan a group session',
			"Read a student's report",
		),
		'institution' => array(
			'Start here',
			'Sign the Collaboration Agreement',
			'Enroll students',
			'See how a student is doing',
			'Ask the program',
		),
		'sponsor'     => array(
			'Start here',
			'Upload the signed agreement',
			'Make an offer',
			'See how your offers are used',
			'Plan an event',
		),
	);

	/** Where the steps for joining Slack stand on the FAQ page. */
	const JOIN_SLACK_ANCHOR = 'join-slack';

	/** How many Recommended guides the panel lists. */
	const RECOMMENDED_MAX = 5;

	/** The guides an account's own guide is chosen from by role, in the design's order, after the Administrator guide. */
	const ROLE_GUIDES = array(
		'student'     => WPCPM_Roles::ROLE_STUDENT,
		'mentor'      => WPCPM_Roles::ROLE_MENTOR,
		'institution' => WPCPM_Roles::ROLE_INSTITUTION,
		'sponsor'     => WPCPM_Roles::ROLE_SPONSOR,
	);

	/**
	 * Everything the panel holds for an account.
	 *
	 * @param WP_User $user The signed-in account.
	 * @return array{guide: string, guide_url: string, ai_mentor: bool, ask: bool, label: string, card: array|null, recommended: array, resources: array, more: array}
	 */
	public static function for_user( WP_User $user ): array {
		$reads  = class_exists( 'WPCPM_Guide_Sources' ) ? WPCPM_Guide_Sources::audiences_for( $user ) : array( 'public' );
		$guide  = self::own_guide( $user, $reads );
		$ai     = self::offers_ai_mentor( $user );
		$guides = class_exists( 'WPCPM_Handbook_Assistant' ) ? (array) WPCPM_Handbook_Assistant::guides() : array();
		$entry  = self::guide_entry( $guides, $guide );

		return array(
			'guide'       => $guide,
			'guide_url'   => $entry['url'],
			'ai_mentor'   => $ai,
			'ask'         => self::may_ask( $user ),
			'label'       => $ai ? __( 'Help and AI Mentor', 'wpcredits-program-manager' ) : __( 'Help', 'wpcredits-program-manager' ),
			'card'        => self::card( $user ),
			'recommended' => in_array( $guide, $reads, true ) ? self::recommended( $guide ) : array(),
			'resources'   => self::resources( $guide, $reads, $user, $guides ),
			'more'        => self::more( $user, $guide, $ai, $guides ),
		);
	}

	/**
	 * The account's own guide, always one it may read (design of 14 December 2026, The panel): the Administrator
	 * guide for an account that manages the program, then the Student, Mentor, Institution or Sponsor guide by the
	 * role it holds, then the first of those four it may read. A role's guide the account may not read is passed
	 * over, so no link leads to a page it cannot open.
	 *
	 * @param WP_User  $user  The account.
	 * @param string[] $reads The audiences it reads (`WPCPM_Guide_Sources::audiences_for()`).
	 * @return string An audience, or '' for none.
	 */
	public static function own_guide( WP_User $user, array $reads ): string {
		$order = array();

		if ( $user->exists() && user_can( $user, WPCPM_Roles::CAP_MANAGE ) ) {
			$order[] = 'administrator';
		}

		foreach ( self::ROLE_GUIDES as $audience => $role ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				$order[] = $audience;
			}
		}

		foreach ( array_merge( $order, array_keys( self::ROLE_GUIDES ) ) as $audience ) {
			if ( in_array( $audience, $reads, true ) ) {
				return $audience;
			}
		}

		return '';
	}

	/**
	 * A guide's entry in `WPCPM_Handbook_Assistant::guides()`: its label and its address, both '' while it has none.
	 * The Administrators' entry there is the WordPress Credits handbook, which Need help? keeps; the Help Center's
	 * own guide for an Administrator is this site's Administrator guide page, the guide its Recommended sections
	 * open, with the entry's Slack channel.
	 *
	 * @param array  $guides The guides.
	 * @param string $guide  An audience, or ''.
	 * @return array{label: string, url: string, slack: string, chat: string}
	 */
	private static function guide_entry( array $guides, string $guide ): array {
		$entry = '' !== $guide && isset( $guides[ $guide ] ) && is_array( $guides[ $guide ] ) ? $guides[ $guide ] : array();

		if ( 'administrator' === $guide ) {
			$entry['label'] = __( 'Administrator guide', 'wpcredits-program-manager' );
			$entry['url']   = self::site_page( 'guide', 'administrator' );
		}

		$url   = esc_url_raw( trim( (string) ( $entry['url'] ?? '' ) ) );
		$label = (string) ( $entry['label'] ?? '' );

		return array(
			'label' => '' !== $url ? $label : '',
			'url'   => '' !== $label ? $url : '',
			'slack' => esc_url_raw( trim( (string) ( $entry['slack'] ?? '' ) ) ),
			'chat'  => trim( (string) ( $entry['chat'] ?? '' ) ),
		);
	}

	/**
	 * Whether the account may use the AI Mentor now: Need help? has started it and its gate lets the account in,
	 * the provider asked when its check has lapsed. The card's route asks this before it draws the card.
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	public static function may_use_ai_mentor( WP_User $user ): bool {
		return class_exists( 'WPCPM_Tutor' ) && WPCPM_Tutor::is_on() && true === WPCPM_Tutor::may_chat( $user );
	}

	/**
	 * Whether a page offers the account the AI Mentor: as `may_use_ai_mentor()`, from the provider's kept check
	 * alone (`WPCPM_Tutor::may_offer()`), so drawing the Help Center never waits on a request to the provider.
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	public static function offers_ai_mentor( WP_User $user ): bool {
		return class_exists( 'WPCPM_Tutor' ) && WPCPM_Tutor::is_on() && WPCPM_Tutor::may_offer( $user );
	}

	/**
	 * Whether the account may ask Need help? on this page.
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	public static function may_ask( WP_User $user ): bool {
		return class_exists( 'WPCPM_Handbook_Assistant' ) && ! is_admin() && (bool) WPCPM_Handbook_Assistant::user_can_ask( $user );
	}

	/**
	 * The card with the next useful step: for a student with a mentor, booking a call, linked to the My mentor view
	 * of the Student Report Card. Nobody else gets a card in this release.
	 *
	 * @param WP_User $user The account.
	 * @return array{title: string, text: string, link: string, url: string}|null
	 */
	public static function card( WP_User $user ): ?array {
		if ( ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true ) || ! class_exists( 'WPCPM_Students_Sync' ) || ! class_exists( 'WPCPM_Students_Dashboard' ) ) {
			return null;
		}

		$mentor   = (array) WPCPM_Students_Sync::get_mentor( $user->ID );
		$name     = isset( $mentor['name'] ) ? trim( (string) $mentor['name'] ) : '';
		$username = isset( $mentor['username'] ) ? trim( (string) $mentor['username'] ) : '';
		$display  = '' !== $name ? $name : ( '' !== $username ? '@' . $username : '' );
		$url      = WPCPM_Students_Dashboard::view_url( WPCPM_Students_Dashboard::VIEW_MENTOR );

		if ( '' === $display || '' === $url ) {
			return null;
		}

		return array(
			'title' => __( 'Book a call with your mentor', 'wpcredits-program-manager' ),
			/* translators: %s: the student's mentor, by name or by WordPress.org username. */
			'text'  => sprintf( __( '%s publishes the hours they are free. Pick one, and add a note so they can prepare.', 'wpcredits-program-manager' ), $display ),
			'link'  => __( 'Book a call', 'wpcredits-program-manager' ),
			'url'   => $url,
		);
	}

	/**
	 * The Recommended guides of a guide: for a guide with a list in `RECOMMENDED`, the sections of it the index has,
	 * each by its own words, in that order; for another the first top-level sections, filled up with the guide's next
	 * sections. At most `RECOMMENDED_MAX`.
	 *
	 * @param string $guide An audience.
	 * @return array<int, array{label: string, url: string}>
	 */
	public static function recommended( string $guide ): array {
		if ( '' === $guide || ! class_exists( 'WPCPM_Guide_Index' ) ) {
			return array();
		}

		$top  = array();
		$own  = array();
		$page = self::site_page( 'guide', $guide );

		foreach ( WPCPM_Guide_Index::sections( $guide ) as $section ) {
			$heading = (string) $section['heading'];
			$url     = self::section_url( (string) $section['url'], 'guide', $guide, $page );

			if ( '' === $url ) {
				continue;
			}

			// The index keeps a heading under the headings it stands under ("A > B"): its own words are the last part.
			$cut   = strrpos( $heading, ' > ' );
			$label = false === $cut ? $heading : substr( $heading, $cut + 3 );
			$key   = mb_strtolower( $label, 'UTF-8' );
			$link  = array(
				'label' => $label,
				'url'   => $url,
			);

			if ( false === $cut ) {
				$top[ $key ] = $link;
			}

			// A heading the guide repeats is linked where it first stands.
			if ( ! isset( $own[ $key ] ) ) {
				$own[ $key ] = $link;
			}
		}

		// A guide with no list of its own: its top-level sections first. A task guide keeps few of them, so the
		// guide's next sections, in its own order, fill the list up; `+` keeps what is there already.
		if ( ! isset( self::RECOMMENDED[ $guide ] ) ) {
			return array_slice( array_values( $top + $own ), 0, self::RECOMMENDED_MAX );
		}

		$out = array();

		foreach ( self::RECOMMENDED[ $guide ] as $heading ) {
			$key = mb_strtolower( $heading, 'UTF-8' );

			if ( isset( $own[ $key ] ) ) {
				$out[] = $own[ $key ];
			}
		}

		return array_slice( $out, 0, self::RECOMMENDED_MAX );
	}

	/**
	 * The More resources: the account's own guide, Program updates (students and mentors, while there is one),
	 * Frequently asked questions (while the FAQ page is published and the account may read it), the account's Slack
	 * channel, as `WPCPM_Handbook_Assistant::guides()` names them, and under the channel how to join Slack.
	 *
	 * @param string     $guide  The account's own guide, an audience or ''.
	 * @param string[]   $reads  The audiences it reads.
	 * @param WP_User    $user   The account.
	 * @param array|null $guides `WPCPM_Handbook_Assistant::guides()`, when the caller has them already.
	 * @return array<int, array{label: string, url: string, external: bool}>
	 */
	public static function resources( string $guide, array $reads, WP_User $user, ?array $guides = null ): array {
		$guides = null !== $guides ? $guides : ( class_exists( 'WPCPM_Handbook_Assistant' ) ? (array) WPCPM_Handbook_Assistant::guides() : array() );
		$entry  = self::guide_entry( $guides, $guide );
		$out    = array();

		if ( '' !== $entry['url'] ) {
			$out[] = self::link( $entry['label'], $entry['url'], false );
		}

		// An account that manages the program also gets the WordPress Credits handbook, which leaves the site.
		$handbook = isset( $guides['administrator'] ) && is_array( $guides['administrator'] ) ? $guides['administrator'] : array();
		$book_url = esc_url_raw( trim( (string) ( $handbook['url'] ?? '' ) ) );

		if ( $user->exists() && user_can( $user, WPCPM_Roles::CAP_MANAGE ) && '' !== $book_url && '' !== (string) ( $handbook['label'] ?? '' ) ) {
			$out[] = self::link( (string) $handbook['label'], $book_url, true );
		}

		if ( in_array( $guide, array( 'student', 'mentor' ), true ) && class_exists( 'WPCPM_Updates' ) ) {
			$newest = WPCPM_Updates::posts( 1, $guide );
			$update = ! empty( $newest ) ? esc_url_raw( (string) get_permalink( $newest[0] ) ) : '';

			if ( '' !== $update ) {
				$out[] = self::link( __( 'Program updates', 'wpcredits-program-manager' ), $update, false );
			}
		}

		$faq = self::faq_url( $user );

		if ( '' !== $faq ) {
			$out[] = self::link( __( 'Frequently asked questions', 'wpcredits-program-manager' ), $faq, false );
		}

		if ( '' !== $entry['slack'] && '' !== $entry['chat'] ) {
			$out[] = self::link( $entry['chat'], $entry['slack'], true );
			$out[] = self::join_slack( $user );
		}

		return $out;
	}

	/**
	 * The More menu: for a student who may use the AI Mentor, what it remembers and its full page on the Student
	 * Report Card; for everybody with one, their own guide.
	 *
	 * @param WP_User    $user   The account.
	 * @param string     $guide  The account's own guide.
	 * @param bool       $ai     Whether the account may use the AI Mentor.
	 * @param array|null $guides `WPCPM_Handbook_Assistant::guides()`, when the caller has them already.
	 * @return array<int, array{label: string, url: string, action: string}>
	 */
	public static function more( WP_User $user, string $guide, bool $ai, ?array $guides = null ): array {
		$out = array();

		if ( $ai && in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true ) && class_exists( 'WPCPM_Students_Dashboard' ) ) {
			if ( class_exists( 'WPCPM_Tutor_Memory' ) && WPCPM_Tutor_Memory::switches_on() && WPCPM_Tutor_Memory::has_memory( (int) $user->ID ) ) {
				$out[] = array(
					'label'  => __( 'What the AI Mentor remembers about you', 'wpcredits-program-manager' ),
					'url'    => '',
					'action' => 'memory',
				);
			}

			$page = WPCPM_Students_Dashboard::view_url( WPCPM_Students_Dashboard::VIEW_AI_MENTOR );

			if ( '' !== $page ) {
				$out[] = array(
					'label'  => __( 'Open the AI Mentor on your Student Report Card', 'wpcredits-program-manager' ),
					'url'    => esc_url_raw( $page ),
					'action' => '',
				);
			}
		}

		$guides = null !== $guides ? $guides : ( class_exists( 'WPCPM_Handbook_Assistant' ) ? (array) WPCPM_Handbook_Assistant::guides() : array() );
		$entry  = self::guide_entry( $guides, $guide );

		if ( '' !== $entry['url'] ) {
			$out[] = array(
				'label'  => $entry['label'],
				'url'    => $entry['url'],
				'action' => '',
			);
		}

		return $out;
	}

	/**
	 * This site's own page of a guide or of the FAQ: of the pages the index reads (`WPCPM_Guide_Sources::pages()`),
	 * the one of that kind and audience published at its path, at its address here, found as
	 * `WPCPM_Handbook_Assistant::guides()` finds a guide's page. '' when there is none, or when that address is on
	 * another host than this site's.
	 *
	 * @param string $kind     `guide` or `faq`.
	 * @param string $audience The page's audience, such as `student`, or `public` for the FAQ.
	 * @return string
	 */
	public static function site_page( string $kind, string $audience ): string {
		if ( ! class_exists( 'WPCPM_Guide_Sources' ) ) {
			return '';
		}

		foreach ( WPCPM_Guide_Sources::pages() as $path => $spec ) {
			$spec = is_array( $spec ) ? $spec + array(
				'kind'     => '',
				'audience' => '',
			) : array(
				'kind'     => '',
				'audience' => '',
			);

			if ( (string) $spec['kind'] !== $kind || (string) $spec['audience'] !== $audience ) {
				continue;
			}

			$page = get_page_by_path( (string) $path );

			if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status ) {
				continue;
			}

			$url = esc_url_raw( (string) get_permalink( $page ) );

			if ( '' !== $url && self::on_this_site( $url ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * A section's address for a link: the guide index keeps each passage's address as it was when the page was
	 * read, which on a copy of the site is the other site's. A guide's or the FAQ's section is linked at this
	 * site's page (`site_page()`) with the section's anchor; the public handbook's stays the handbook's, which is
	 * another site. '' when the kept address is not http, or this site has no page for the section.
	 *
	 * @param string      $stored   The address the index keeps.
	 * @param string      $kind     `guide`, `faq` or `handbook`.
	 * @param string      $audience The passage's audience.
	 * @param string|null $page     `site_page( $kind, $audience )`, when the caller has it already.
	 * @return string
	 */
	public static function section_url( string $stored, string $kind, string $audience, ?string $page = null ): string {
		$stored = esc_url_raw( trim( $stored ) );

		if ( '' === $stored || 0 !== strpos( $stored, 'http' ) ) {
			return '';
		}

		if ( 'handbook' === $kind ) {
			return $stored;
		}

		$page = null !== $page ? $page : self::site_page( $kind, $audience );

		if ( '' === $page ) {
			return '';
		}

		$hash = strpos( $stored, '#' );

		return (string) preg_replace( '/#.*$/', '', $page ) . ( false === $hash ? '' : substr( $stored, $hash ) );
	}

	/**
	 * Whether an address is on this site's host.
	 *
	 * @param string $url The address.
	 * @return bool
	 */
	private static function on_this_site( string $url ): bool {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $home ) && is_string( $host ) && strtolower( $home ) === strtolower( $host );
	}

	/**
	 * The FAQ page's address while it is published, has no password and the account may read it; '' otherwise.
	 *
	 * @param WP_User $user The account.
	 * @return string
	 */
	private static function faq_url( WP_User $user ): string {
		if ( ! class_exists( 'WPCPM_Guide_Sources' ) ) {
			return '';
		}

		foreach ( WPCPM_Guide_Sources::pages() as $path => $spec ) {
			if ( 'faq' !== ( $spec['kind'] ?? '' ) ) {
				continue;
			}

			$page = get_page_by_path( (string) $path );

			if ( $page instanceof WP_Post && 'publish' === $page->post_status && '' === (string) $page->post_password && WPCPM_Content_Access::can_view( $page, $user ) ) {
				return esc_url_raw( (string) get_permalink( $page ) );
			}
		}

		return '';
	}

	/**
	 * How to join Slack, for a reader who has no account there yet: the steps on the FAQ page while the reader may
	 * open it, and the WordPress community's own page about its Slack until then. The one place that says where the
	 * steps are: the dashboards' menus, the Help Center and the page a student registers on all ask here.
	 *
	 * @param WP_User|null $user The reader; the current one, signed in or not, when none is given.
	 * @return array{label: string, url: string, external: bool}
	 */
	public static function join_slack( ?WP_User $user = null ): array {
		$faq = self::faq_url( null !== $user ? $user : wp_get_current_user() );

		return self::link(
			__( 'Join the WordPress Slack', 'wpcredits-program-manager' ),
			'' !== $faq ? $faq . '#' . self::JOIN_SLACK_ANCHOR : 'https://make.wordpress.org/chat/',
			'' === $faq
		);
	}

	/**
	 * One link of a list.
	 *
	 * @param string $label    What it reads.
	 * @param string $url      Where it goes.
	 * @param bool   $external Whether it leaves the site.
	 * @return array{label: string, url: string, external: bool}
	 */
	private static function link( string $label, string $url, bool $external ): array {
		return array(
			'label'    => $label,
			'url'      => $url,
			'external' => $external,
		);
	}
}
