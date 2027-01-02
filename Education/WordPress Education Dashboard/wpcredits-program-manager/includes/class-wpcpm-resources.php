<?php
/**
 * Tools and resources: what each role is given to ask, to read and to use, in one list.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one list of the program's links for a role (1.123.149). Three places take their rows from it: the page Tools and
 * resources of each dashboard, More resources in the Help Center, and the guide and Slack lines of each dashboard's Help.
 *
 * - The rows here are the ones the plugin knows: their names and addresses come from the classes that own them, and a row
 *   is there only while what it leads to is there.
 * - Each row has a name of its own (`join-slack`, `faq`), the same for every role that has it, so a person with two roles
 *   gets it once.
 * - What Administrators change is `WPCPM_Resources_Store`'s: a built-in row they hid is in none of the three places, and
 *   a row they added is on the page and in More resources.
 * - Who a person is goes by what the program knows of them (`roles_of()`), never by the account's role alone. A school
 *   has the built-in rows from the start, and the added ones once its agreement is accepted.
 */
final class WPCPM_Resources {

	/** The groups of the links. */
	const GROUP_SLACK  = 'slack';
	const GROUP_GUIDES = 'guides';
	const GROUP_TOOLS  = 'tools';

	/** The roles, as the guides, the updates and the frames name them. */
	const ROLES = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' );

	/** The address of the sponsors' offers on the page: on the heading over them, so a link to it shows the heading. */
	const OFFERS = 'wpcpm-tools';

	/**
	 * The page's name, in the menu and over the page.
	 *
	 * @return string
	 */
	public static function title(): string {
		return __( 'Tools and resources', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence under the page's name.
	 *
	 * @return string
	 */
	public static function lede(): string {
		return __( 'Pick a tool and start making something.', 'wpcredits-program-manager' );
	}

	/**
	 * The page's line in a dashboard's menu: after Program updates, before Help.
	 *
	 * @param string $url     The page's address on that dashboard.
	 * @param bool   $current Whether it is the page being read.
	 * @return array As `WPCPM_Dashboard_Frame::item()` makes it.
	 */
	public static function item( string $url, bool $current ): array {
		return WPCPM_Dashboard_Frame::item( self::title(), $url, 'bookmark', array( 'current' => $current ) );
	}

	/**
	 * The page under its head: the tools as a store to pick from (`WPCPM_Tools_Page::store()`), then Slack and the guides
	 * side by side, a row of theirs being a link and what it is for. While a tool's own page is asked, that page stands in
	 * place of all of it.
	 *
	 * @param string        $role   The dashboard's role.
	 * @param WP_User       $reader Who reads it.
	 * @param bool          $own    As `groups()` takes it.
	 * @param callable|null $keep   As `groups()` takes it.
	 * @param callable|null $offers Draws the sponsors' offers with the reader's codes (`WPCPM_Sponsor_Tools::render()`):
	 *                              escaped markup or ''.
	 * @param string        $school As `groups()` takes it.
	 * @param string        $here   The page's own address on that dashboard, not escaped: a tool's page is asked on it.
	 * @return string Escaped markup.
	 */
	public static function page( string $role, WP_User $reader, bool $own, ?callable $keep = null, ?callable $offers = null, string $school = '', string $here = '' ): string {
		if ( '' !== WPCPM_Tools_Page::opened() ) {
			return WPCPM_Playground_Page::body();
		}

		$groups = self::groups( $role, $reader, $own, $keep, $school );
		$out    = WPCPM_Tools_Page::store( $groups[ self::GROUP_TOOLS ] ?? array(), null !== $offers ? trim( (string) $offers() ) : '', $here );
		$lists  = '';

		unset( $groups[ self::GROUP_TOOLS ] );

		foreach ( array_intersect_key( self::group_names(), $groups ) as $group => $name ) {
			$lists .= '<section class="wpcpm-ui-block">' . WPCPM_UI::heading( $name, 'h3' ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) )
				. implode( '', array_map( array( __CLASS__, 'row_html' ), $groups[ $group ] ) ) . WPCPM_UI::list_close() . '</section>';
		}

		$out .= '' !== $lists ? '<div class="wpcpm-shelf-two">' . $lists . '</div>' : '';

		return '' !== $out ? $out : '<p class="wpcpm-overview__quiet">' . esc_html__( 'Nothing to show here yet.', 'wpcredits-program-manager' ) . '</p>';
	}

	/**
	 * A link and what it is for, as the page's rows are, for a tool's own page.
	 *
	 * @param string $label Its name.
	 * @param string $url   Where it leads.
	 * @param string $about What it is for.
	 * @return string Escaped markup.
	 */
	public static function link( string $label, string $url, string $about ): string {
		return self::row_html( self::row( self::GROUP_TOOLS, $label, $url, $about ) );
	}

	/**
	 * One row of the page. A link that leaves the site has the Help Center's mark: the icon after its name, words for a
	 * screen reader, and a tab of its own.
	 *
	 * @param array $row As `row()` makes it.
	 * @return string Escaped markup.
	 */
	private static function row_html( array $row ): string {
		$name = '<a href="' . esc_url( $row['url'] ) . '"' . ( $row['external'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $row['label'] )
			. ( $row['external'] ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' ) . '</span>' : '' ) . '</a>';

		return WPCPM_UI::row(
			array(
				'name_html' => $name,
				'mark'      => $row['external'] ? WPCPM_Icons::svg( 'external', 16 ) : '',
				'facts'     => array( $row['about'] ),
			)
		);
	}

	/**
	 * The groups' names, in the order of **All links** and of the Help Center; the page itself opens with the tools.
	 *
	 * @return array<string, string>
	 */
	public static function group_names(): array {
		return array(
			self::GROUP_SLACK  => __( 'Slack', 'wpcredits-program-manager' ),
			self::GROUP_GUIDES => __( 'Guides and answers', 'wpcredits-program-manager' ),
			self::GROUP_TOOLS  => __( 'Tools', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The page's rows: those of the dashboard's role, and on the reader's own dashboard those of their other roles after
	 * them, each once; in each group the built-in rows, then the added ones. A group without a row is left out.
	 *
	 * @param string        $role   The dashboard's role, one of `ROLES`.
	 * @param WP_User       $reader Who reads it.
	 * @param bool          $own    Whether the dashboard is the reader's own. On somebody else's an Administrator sees
	 *                              what that dashboard has, and nothing of their own.
	 * @param callable|null $keep   An address => the same with whose dashboard an Administrator is looking at, for the
	 *                              pages of this site that draw in the dashboard's frame.
	 * @param string        $school On the Institution Dashboard, the record ID of the school it is drawn for: without one
	 *                              whose agreement is accepted, that dashboard has no added row of its own.
	 * @return array<string, array<string, array>> A group => its rows, each by its name.
	 */
	public static function groups( string $role, WP_User $reader, bool $own, ?callable $keep = null, string $school = '' ): array {
		$others = $own ? self::roles_of( $reader ) : array();
		$rows   = self::built_in( $role, $reader, $keep );
		$given  = 'institution' !== $role || WPCPM_Institution_Agreement::is_settled( $school ) ? array( $role ) : array();

		foreach ( $others as $other ) {
			$rows += self::built_in( $other, $reader );
		}

		return self::by_group( $rows + self::added( array_merge( $given, self::given( $others, $reader ) ) ) );
	}

	/**
	 * The roles of a person whose added rows they are given: all of theirs, but Institutions only once the agreement of
	 * the school they act for is accepted, for its Representative and its tutors alike.
	 *
	 * @param string[] $roles  Their roles, as `roles_of()` answers them.
	 * @param WP_User  $reader The person.
	 * @return string[]
	 */
	private static function given( array $roles, WP_User $reader ): array {
		return in_array( 'institution', $roles, true ) && ! WPCPM_Institution_Agreement::is_settled( WPCPM_Institution_Members::institution_of( $reader ) )
			? array_values( array_diff( $roles, array( 'institution' ) ) )
			: $roles;
	}

	/**
	 * Rows put in the page's groups, a group without a row left out.
	 *
	 * @param array<string, array> $rows Rows by their names.
	 * @return array<string, array<string, array>>
	 */
	private static function by_group( array $rows ): array {
		$out = array();

		foreach ( array_keys( self::group_names() ) as $group ) {
			$held = array_filter(
				$rows,
				static function ( array $row ) use ( $group ): bool {
					return $row['group'] === $group;
				}
			);

			if ( array() !== $held ) {
				$out[ $group ] = $held;
			}
		}

		return $out;
	}

	/**
	 * The built-in rows a role is shown: those the plugin knows, without the ones an Administrator hid.
	 *
	 * @param string        $role   As `known()` takes it.
	 * @param WP_User       $reader As `known()` takes it.
	 * @param callable|null $keep   As `groups()` takes it.
	 * @return array<string, array> As `known()` answers it.
	 */
	public static function built_in( string $role, WP_User $reader, ?callable $keep = null ): array {
		return self::without_hidden( self::known( $role, $reader, $keep ) );
	}

	/**
	 * The rows Administrators added for some roles, in their order.
	 *
	 * @param string[] $roles Of `ROLES`.
	 * @return array<string, array> As `known()` answers it.
	 */
	private static function added( array $roles ): array {
		return array_map(
			static function ( array $row ): array {
				return self::row( $row['group'], $row['name'], $row['url'], $row['about'] );
			},
			class_exists( 'WPCPM_Resources_Store' ) ? WPCPM_Resources_Store::rows_for( $roles ) : array()
		);
	}

	/**
	 * Some built-in rows without the ones an Administrator hid.
	 *
	 * @param array<string, array> $rows Rows by their names.
	 * @return array<string, array>
	 */
	private static function without_hidden( array $rows ): array {
		return class_exists( 'WPCPM_Resources_Store' ) ? array_diff_key( $rows, array_flip( WPCPM_Resources_Store::hidden() ) ) : $rows;
	}

	/**
	 * The rows the plugin knows for a role, as the site has them now, the hidden ones too.
	 *
	 * @param string        $role   One of `ROLES`; any other has the FAQ alone.
	 * @param WP_User       $reader Who reads them: the FAQ is there for a reader who may open it.
	 * @param callable|null $keep   As `groups()` takes it.
	 * @return array<string, array> A row by its name: `label`, `url`, `group`, `about` (what it is for) and `external`
	 *                              (whether it leaves the site).
	 */
	public static function known( string $role, WP_User $reader, ?callable $keep = null ): array {
		return self::slack_rows( $role, $reader ) + self::guide_rows( $role, $reader, $keep ) + self::tool_rows( $role );
	}

	/**
	 * More resources in the Help Center: the one guide it opens for a person with the lines of its role, for whoever
	 * manages the program the handbook, and then the rows Administrators added for any role of theirs. Program updates are
	 * a line there for students and mentors alone.
	 *
	 * The Help Center may open a guide because the person can read it, without the role it is for, or no guide at all while
	 * theirs is not published. Such a guide is a line like any other and brings none of its role's: under it stand the lines
	 * of the first role the person has, or the FAQ alone.
	 *
	 * @param string  $guide  The guide's audience, one of `ROLES`, or '' for a person who may read none.
	 * @param WP_User $reader The person.
	 * @return array<int, array{label: string, url: string, external: bool}>
	 */
	public static function for_help_center( string $guide, WP_User $reader ): array {
		$roles   = self::roles_of( $reader );
		$manages = in_array( 'administrator', $roles, true );
		$role    = in_array( $guide, $roles, true ) ? $guide : (string) reset( $roles );
		$rows    = self::built_in( $role, $reader ) + array_intersect_key( self::built_in( $guide, $reader ), array( 'guide-' . $guide => true ) );

		if ( $manages && 'administrator' !== $role ) {
			$rows += array_intersect_key( self::built_in( 'administrator', $reader ), array( 'handbook' => true ) );
		}

		$order = array( 'guide-' . $guide, 'handbook', 'updates', 'faq', 'channel', 'channel-mentors', 'join-slack' );

		if ( ! in_array( $role, array( 'student', 'mentor' ), true ) ) {
			unset( $rows['updates'] );
		}

		$added = self::added( self::given( $roles, $reader ) );
		$rows += $added;
		$out   = array();

		foreach ( self::by_group( $added ) as $held ) {
			$order = array_merge( $order, array_keys( $held ) );
		}

		foreach ( $order as $name ) {
			if ( isset( $rows[ $name ] ) ) {
				$out[] = array(
					'label'    => $rows[ $name ]['label'],
					'url'      => esc_url_raw( $rows[ $name ]['url'] ),
					// The person's own guide opens in its place, wherever it is.
					'external' => 'guide-' . $guide !== $name && $rows[ $name ]['external'],
				);
			}
		}

		return $out;
	}

	/**
	 * A dashboard's Help lines about its guide and Slack: the guide, Start here for students or the handbook for
	 * Administrators, the channel, and directly under it how to join. The channel alone opens a sign-in page for somebody
	 * who has no Slack account yet, and nothing there says how to get one; the words name the WordPress Slack, since many
	 * people have a Slack account from work, which does not open it.
	 *
	 * @param string $role The dashboard's role.
	 * @param array  $args `on_guide` (bool: the guide is the page being read), `keep` (as `groups()` takes it), `channel`
	 *                     (what the dashboard calls the channel; without it, what the guides call it).
	 * @return array[] Menu items, as `WPCPM_Dashboard_Frame::item()` makes them.
	 */
	public static function help( string $role, array $args = array() ): array {
		$reader = wp_get_current_user();
		$rows   = self::without_hidden( self::slack_rows( $role, $reader ) + self::guide_rows( $role, $reader, $args['keep'] ?? null, false ) );
		$own    = 'guide-' . $role;
		$icons  = array(
			$own              => 'book',
			'start-here'      => 'route',
			'handbook'        => 'file',
			'channel'         => 'slack',
			'channel-mentors' => 'slack',
			'join-slack'      => 'book',
		);
		$out    = array();

		// The Sponsor guide's line waits for the page of this site, which draws in the dashboard's frame.
		if ( 'sponsor' === $role && '' === self::guide_page( $role ) ) {
			unset( $rows[ $own ] );
		}

		foreach ( $icons as $name => $icon ) {
			if ( ! isset( $rows[ $name ] ) ) {
				continue;
			}

			$label = 'channel' === $name && isset( $args['channel'] ) ? (string) $args['channel'] : $rows[ $name ]['label'];
			$out[] = WPCPM_Dashboard_Frame::item( $label, $rows[ $name ]['url'], $icon, $own === $name ? array( 'current' => ! empty( $args['on_guide'] ) ) : array() );
		}

		return $out;
	}

	/**
	 * How to join Slack and the role's channel. A role with no channel gets neither: the channel alone opens a sign-in
	 * page for somebody who has no account there, and the way in alone leads nowhere the program is.
	 *
	 * @param string  $role   The role.
	 * @param WP_User $reader Who reads them.
	 * @return array<string, array>
	 */
	private static function slack_rows( string $role, WP_User $reader ): array {
		$guide = self::guide_of( $role );
		$chat  = trim( (string) ( $guide['chat'] ?? '' ) );
		$slack = trim( (string) ( $guide['slack'] ?? '' ) );

		if ( '' === $chat || '' === $slack ) {
			return array();
		}

		$channel = 'mentor' === $role
			? array( 'channel-mentors' => self::row( self::GROUP_SLACK, $chat, $slack, __( 'The mentors\' own channel, for questions that come up while you mentor.', 'wpcredits-program-manager' ) ) )
			: array( 'channel' => self::row( self::GROUP_SLACK, $chat, $slack, __( 'Where students and the program team talk.', 'wpcredits-program-manager' ) ) );
		$join    = array();

		if ( class_exists( 'WPCPM_Help_Center_Content' ) ) {
			$link = WPCPM_Help_Center_Content::join_slack( $reader );
			$join = array( 'join-slack' => self::row( self::GROUP_SLACK, $link['label'], $link['url'], __( 'The steps to get an account, if you have none yet.', 'wpcredits-program-manager' ) ) );
		}

		return $join + $channel;
	}

	/**
	 * What a role reads: its guide, Start here for students, the handbook for Administrators, the FAQ and the newest of
	 * the program's updates.
	 *
	 * @param string        $role   The role.
	 * @param WP_User       $reader Who reads them.
	 * @param callable|null $keep   As `groups()` takes it.
	 * @param bool          $all    False leaves out the FAQ and the updates, which a menu's Help has no line for and which
	 *                              are looked up.
	 * @return array<string, array>
	 */
	private static function guide_rows( string $role, WP_User $reader, ?callable $keep, bool $all = true ): array {
		$rows  = array();
		$guide = self::guide_of( $role );
		$label = trim( (string) ( $guide['label'] ?? '' ) );
		$url   = trim( (string) ( $guide['url'] ?? '' ) );
		$about = __( 'How to do each of your tasks on this site.', 'wpcredits-program-manager' );

		$page  = self::guide_page( $role );

		if ( 'administrator' === $role ) {
			// The entry of the guides is the handbook; the guide to this site's dashboards is a page here.
			if ( '' !== $page ) {
				$rows['guide-administrator'] = self::row( self::GROUP_GUIDES, __( 'Administrator guide', 'wpcredits-program-manager' ), $page, $about );
			}

			if ( '' !== $label && '' !== $url ) {
				$rows['handbook'] = self::row( self::GROUP_GUIDES, $label, $url, __( 'The program\'s public handbook, on make.wordpress.org.', 'wpcredits-program-manager' ) );
			}
		} elseif ( '' !== $label && '' !== $url ) {
			// This site's own guide draws in the dashboard's frame; the handbook's page, the address until this site publishes
			// its own, is another site's and is linked as it is.
			$rows[ 'guide-' . $role ] = self::row( self::GROUP_GUIDES, $label, null !== $keep && $url === $page ? (string) $keep( $url ) : $url, $about );
		}

		$start = 'student' === $role && class_exists( 'WPCPM_Start_Pages' ) ? (string) WPCPM_Start_Pages::start_url() : '';

		if ( '' !== $start ) {
			$rows['start-here'] = self::row( self::GROUP_GUIDES, __( 'Start here', 'wpcredits-program-manager' ), $start, __( 'What to do in your first week.', 'wpcredits-program-manager' ) );
		}

		if ( ! $all ) {
			return $rows;
		}

		$faq = class_exists( 'WPCPM_Help_Center_Content' ) ? WPCPM_Help_Center_Content::faq( $reader ) : null;

		if ( null !== $faq ) {
			$rows['faq'] = self::row( self::GROUP_GUIDES, $faq['label'], $faq['url'], __( 'Short answers to what people ask about the program.', 'wpcredits-program-manager' ) );
		}

		$newest = class_exists( 'WPCPM_Updates' ) && in_array( $role, self::ROLES, true ) ? WPCPM_Updates::posts( 1, $role ) : array();

		if ( ! empty( $newest ) ) {
			$url             = (string) get_permalink( $newest[0] );
			$rows['updates'] = self::row( self::GROUP_GUIDES, __( 'Program updates', 'wpcredits-program-manager' ), null !== $keep ? (string) $keep( $url ) : $url, __( 'The latest news from the program, and the earlier posts.', 'wpcredits-program-manager' ) );
		}

		return $rows;
	}

	/**
	 * What a role uses: the tools everybody has, and the Team Matcher for students. The sponsors' offers are no rows; the
	 * Report Cards draw them.
	 *
	 * @param string $role The role.
	 * @return array<string, array>
	 */
	private static function tool_rows( string $role ): array {
		$rows = array();

		foreach ( in_array( $role, self::ROLES, true ) ? WPCPM_Tools_Page::known() : array() as $id => list( $label, $url, $about ) ) {
			$rows[ $id ] = self::row( self::GROUP_TOOLS, $label, $url, $about );
		}

		$matcher = 'student' === $role && class_exists( 'WPCPM_Start_Pages' ) ? (string) WPCPM_Start_Pages::matcher_url() : '';

		if ( '' !== $matcher ) {
			$rows['team-matcher'] = self::row( self::GROUP_TOOLS, __( 'Team Matcher', 'wpcredits-program-manager' ), $matcher, __( 'Not sure which contribution team to join? Answer a few short questions and the Team Matcher suggests teams that fit you. You can change your mind later.', 'wpcredits-program-manager' ) );
		}

		return $rows;
	}

	/**
	 * A role's entry in the guides: the names and addresses of its guide and its channel.
	 *
	 * @param string $role The role.
	 * @return array
	 */
	private static function guide_of( string $role ): array {
		$guides = class_exists( 'WPCPM_Handbook_Assistant' ) ? (array) WPCPM_Handbook_Assistant::guides() : array();

		return isset( $guides[ $role ] ) && is_array( $guides[ $role ] ) ? $guides[ $role ] : array();
	}

	/**
	 * The roles a person has in the program, an Administrator's first.
	 *
	 * As the program knows them (`WPCPM_Notices::applies_to()`), not as the account's roles say: an Administrator who
	 * mentors never holds the Mentor role, and an account can keep a role after what it stood for has ended. For a mentor
	 * it is whether they mentor now: `applies_to()` counts, while the site does not keep the record itself, somebody whose
	 * mentoring ended, since the mark that names their record stays. For a sponsor it is whether they act for one now:
	 * `applies_to()` goes by the account's role there.
	 *
	 * @param WP_User $user The person.
	 * @return string[] Of `ROLES`.
	 */
	public static function roles_of( WP_User $user ): array {
		if ( ! $user->exists() ) {
			return array();
		}

		$roles = user_can( $user, WPCPM_Roles::CAP_MANAGE ) ? array( 'administrator' ) : array();

		if ( ! class_exists( 'WPCPM_Notices' ) ) {
			return $roles;
		}

		$now = array(
			'student'     => WPCPM_Notices::applies_to( 'student', $user ),
			'mentor'      => WPCPM_Mentors_Dashboard::is_active_mentor( $user ),
			'institution' => WPCPM_Notices::applies_to( 'institution', $user ),
			'sponsor'     => WPCPM_Sponsor_Members::is_member( $user ),
		);

		return array_merge( $roles, array_keys( array_filter( $now ) ) );
	}

	/**
	 * One row.
	 *
	 * @param string $group The group it stands in.
	 * @param string $label Its name, which is the link.
	 * @param string $url   Where it leads.
	 * @param string $about What it is for.
	 * @return array{group: string, label: string, url: string, about: string, external: bool}
	 */
	private static function row( string $group, string $label, string $url, string $about ): array {
		return array(
			'group'    => $group,
			'label'    => $label,
			'url'      => $url,
			'about'    => $about,
			'external' => self::leaves( $url ),
		);
	}

	/**
	 * Where this site publishes a role's guide: the page at `<role>-guide`, while it is published.
	 *
	 * @param string $role The role.
	 * @return string An address, or ''.
	 */
	private static function guide_page( string $role ): string {
		$page = '' === $role ? null : get_page_by_path( $role . '-guide' );

		return $page instanceof WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/**
	 * Whether an address leaves this site.
	 *
	 * @param string $url The address.
	 * @return bool
	 */
	public static function leaves( string $url ): bool {
		$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) && strtolower( $host ) !== strtolower( (string) $home );
	}
}
