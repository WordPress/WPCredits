<?php
/**
 * Administrator Dashboard - one company's page in the Sponsors view (1.123.143).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One company, at `?wpcpm_view=sponsors&wpcpm_sponsor=<key>`: its record's form, its people, its agreement and its reports,
 * which the wp-admin Sponsors screen kept on four tabs. Everything here is for Administrators; what the company sees is its
 * Sponsor Dashboard, which its Overview links to.
 *
 * A company is six short pages (`pages()`), each at an address of its own, `&wpcpm_sponsor_page=<page>`, with the Overview at the
 * bare one. Each part is an article with an id of its own, `wpcpm-` and one of `WPCPM_Return::PARTS`, on the page `PAGE_OF`
 * names: an address built for a part opens its page. A press names its part, comes back to it, and its outcome is said there
 * (`message()`). The handlers stay in the classes that own what they write.
 */
final class WPCPM_Sponsor_Record_View {

	/** The argument that opens the form that adds a company, in place of the list. */
	const ARG_ADD = 'wpcpm_sponsors_add';

	/** The argument that opens one of a company's pages, by its key in `pages()`; without it, or with a key of none, its Overview. */
	const ARG_PAGE = 'wpcpm_sponsor_page';

	/** The page each part of a company stands on; a part not named here is on the Overview. */
	const PAGE_OF = array(
		'sponsor-record'    => 'record',
		'sponsor-people'    => 'accounts',
		'sponsor-agreement' => 'agreement',
		'sponsor-reports'   => 'reports',
		'sreport-editor'    => 'reports',
		'sponsor-offers'    => 'offers',
	);

	/**
	 * What the last press did, tone, text and part, until the part it was made on has said it; null for nothing.
	 *
	 * @var array|null
	 */
	private static $said = null;

	/*
	 * ---- addresses ---------------------------------------------------------------
	 */

	/**
	 * One company: its Overview, or the page that holds one of its parts.
	 *
	 * @param string $key    The company's key.
	 * @param string $anchor The part to open at, without `wpcpm-`: one of `PAGE_OF`, or a box of the record's form, such as
	 *                       `record-status`; '' for the top of its Overview.
	 * @return string Not escaped; '' for a value that is no key and while the dashboard has no page.
	 */
	public static function url( string $key, string $anchor = '' ): string {
		if ( ! WPCPM_Sponsors_Index::is_key( $key ) || '' === (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		$page = 0 === strpos( $anchor, 'record-' ) ? 'record' : ( self::PAGE_OF[ $anchor ] ?? '' );

		return self::page_url( $key, $page ) . ( '' !== $anchor ? '#wpcpm-' . sanitize_key( $anchor ) : '' );
	}

	/**
	 * One of a company's pages, at its top.
	 *
	 * @param string $key  The company's key, checked by the caller.
	 * @param string $page The page, by its key in `pages()`; '' for the Overview.
	 * @return string Not escaped.
	 */
	private static function page_url( string $key, string $page ): string {
		$url = (string) add_query_arg( WPCPM_Administrators_Dashboard::ARG_SPONSOR, rawurlencode( $key ), WPCPM_Administrators_Dashboard::view_url( WPCPM_Sponsors_View::VIEW ) );

		return '' !== $page ? (string) add_query_arg( self::ARG_PAGE, $page, $url ) : $url;
	}

	/**
	 * One report in its editor, on its company's page.
	 *
	 * @param int    $report The report.
	 * @param string $key    The company's key; without it the page finds the company by the report.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function report_url( int $report, string $key = '' ): string {
		if ( '' === (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		$url = self::url( $key );

		return (string) add_query_arg( WPCPM_Sponsor_Report_Files::ARG_EDITOR, $report, '' !== $url ? $url : WPCPM_Administrators_Dashboard::view_url( WPCPM_Sponsors_View::VIEW ) ) . '#wpcpm-sreport-editor';
	}

	/**
	 * The form that adds a company.
	 *
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function add_url(): string {
		return '' === (string) WPCPM_Administrators_Dashboard::page_url() ? '' : (string) add_query_arg( self::ARG_ADD, 1, WPCPM_Administrators_Dashboard::view_url( WPCPM_Sponsors_View::VIEW ) );
	}

	/*
	 * ---- the pages ---------------------------------------------------------------
	 */

	/**
	 * Draw one of a company's pages, or one of its reports in the editor when the address names one.
	 *
	 * @param string $key   The company's key, as the address names it; '' when it names a report alone.
	 * @param array  $frame `page_name` and `messages`, as `WPCPM_Administrators_Dashboard::people_frame()` gives them.
	 */
	public static function render( string $key, array $frame = array() ): void {
		self::$said = self::outcome();

		$asked  = WPCPM_Request::id( WPCPM_Sponsor_Report_Files::ARG_EDITOR );
		$report = self::report( $asked );

		// The report knows whose it is, so a link that names it alone, or beside another company, opens the right page.
		$key = null !== $report ? WPCPM_Sponsor_Report::sponsor_of( $report ) : trim( $key );
		$row = WPCPM_Sponsors_Index::row( $key );

		if ( null === $row ) {
			self::head( $frame, __( 'No such sponsor', 'wpcredits-program-manager' ), $asked > 0 && '' === $key ? self::report_gone() : __( 'That link names no sponsor on this site.', 'wpcredits-program-manager' ) );
			self::leftover();

			return;
		}

		$members = WPCPM_Sponsor_Members::members_of( $key );
		$offers  = WPCPM_Sponsor_Offers::offers_of( $key );
		$pages   = self::pages( $key, count( $members ), count( $offers ) );

		// A report is one of the reports, the one in its editor and the one that is gone.
		$page = $asked > 0 ? 'reports' : WPCPM_Request::key( self::ARG_PAGE );
		$page = isset( $pages[ $page ] ) ? $page : '';

		self::company_head( $frame, $key, $row, '' === $page );
		self::page_links( self::name( $key, $row ), $pages, $page );

		if ( null !== $report ) {
			self::leftover( 'sreport-editor' );
			WPCPM_Sponsor_Report_Screen::render_editor( (int) $report->ID, self::message( 'sreport-editor' ) );

			return;
		}

		if ( $asked > 0 && null === self::$said ) {
			self::$said = array(
				'tone' => 'warning',
				'text' => self::report_gone(),
				'part' => 'sponsor-reports',
			);
		}

		self::leftover( '' === $page ? 'sponsor-now' : (string) array_search( $page, self::PAGE_OF, true ) );

		switch ( $page ) {
			case 'record':
				WPCPM_Sponsor_Record_Form::edit( $key, $row, self::message( 'sponsor-record' ) );
				break;
			case 'accounts':
				self::people( $key, $row, $members );
				break;
			case 'agreement':
				self::agreement( $key );
				break;
			case 'reports':
				self::reports( $key, $row );
				break;
			case 'offers':
				self::offers( $key, $row, $members, $offers );
				break;
			default:
				self::now( $key, $row, $members, $offers );
				self::facts( $key, $row );
				self::interests( $row );
		}
	}

	/**
	 * The pages a company is split into, in the order they are read; the ones that are a list with how many it holds.
	 *
	 * @param string $key     The company's key.
	 * @param int    $members How many accounts it has.
	 * @param int    $offers  How many offers.
	 * @return array[] Page => `label`, `href`, and `count` for a list.
	 */
	private static function pages( string $key, int $members, int $offers ): array {
		$pages = array(
			''          => array( 'label' => __( 'Overview', 'wpcredits-program-manager' ) ),
			'record'    => array( 'label' => __( 'Record', 'wpcredits-program-manager' ) ),
			'accounts'  => array(
				'label' => __( 'Accounts', 'wpcredits-program-manager' ),
				'count' => $members,
			),
			'agreement' => array( 'label' => __( 'Agreement', 'wpcredits-program-manager' ) ),
			'reports'   => array(
				'label' => __( 'Reports', 'wpcredits-program-manager' ),
				'count' => count( WPCPM_Sponsor_Report::reports_of( $key ) ),
			),
			'offers'    => array(
				'label' => __( 'Offers', 'wpcredits-program-manager' ),
				'count' => $offers,
			),
		);

		foreach ( $pages as $page => $item ) {
			$pages[ $page ]['href'] = self::page_url( $key, (string) $page );
		}

		return $pages;
	}

	/**
	 * The row of links to those pages, under the company's name.
	 *
	 * @param string  $name  The company's name.
	 * @param array[] $pages As `pages()` gives them.
	 * @param string  $here  The page shown.
	 */
	private static function page_links( string $name, array $pages, string $here ): void {
		$pages[ $here ]['current'] = true;

		$markup = WPCPM_UI::pages(
			array(
				'label' => $name,
				'items' => array_values( $pages ),
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
	}

	/**
	 * The way back to the list, at the head of every page.
	 *
	 * @return string Escaped markup.
	 */
	private static function back(): string {
		return WPCPM_UI::button(
			array(
				'label' => __( 'Back to All sponsors', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
				'href'  => (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Sponsors_View::VIEW ),
				'side'  => 'front',
			)
		);
	}

	/**
	 * Draw the page that adds a company.
	 *
	 * @param array $frame As in `render()`.
	 */
	public static function render_add( array $frame ): void {
		self::$said = self::outcome();

		self::head(
			$frame,
			__( 'Add a sponsor', 'wpcredits-program-manager' ),
			__( 'Nobody is emailed. Its page opens next: there you give it an account once its status is Approved.', 'wpcredits-program-manager' )
		);
		self::leftover( 'sponsor-add' );
		WPCPM_Sponsor_Record_Form::add( self::message( 'sponsor-add' ) );
	}

	/**
	 * The page's name, a title, one line under it with the way back to the list, and the dashboard's own messages.
	 *
	 * @param array      $frame   As in `render()`.
	 * @param string     $title   The title.
	 * @param string     $lede    The line under it, or ''.
	 * @param string     $facts   Escaped markup under the title, or ''.
	 * @param array|null $buttons The head's buttons, escaped markup, the way back after them; null when `$facts` holds the way back.
	 */
	private static function head( array $frame, string $title, string $lede, string $facts = '', ?array $buttons = array() ): void {
		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		echo '<header class="wpcpm-head wpcpm-sponsor-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( (string) $frame['page_name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the dashboard's page_name().
		printf( '<p class="wpcpm-head__title">%s</p>', WPCPM_UI::breakable( $title ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::breakable().
		echo $facts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.

		if ( '' !== $lede ) {
			printf( '<p class="wpcpm-head__lede">%s</p>', wp_kses( $lede, array( 'a' => array( 'href' => array() ) ) ) );
		}

		if ( null !== $buttons ) {
			echo '<div class="wpcpm-head__actions">' . implode( '', $buttons ) . self::back() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		}

		echo '</div></header>';

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}
	}

	/**
	 * The head of a company's page: its name and its status, and on its Overview its website, what of its waits for an
	 * Administrator and where that is decided, and its Sponsor Dashboard as the company sees it. The other pages start higher.
	 *
	 * @param array  $frame As in `render()`.
	 * @param string $key   The company's key.
	 * @param array  $row   Its record.
	 * @param bool   $whole Whether the page is its Overview.
	 */
	private static function company_head( array $frame, string $key, array $row, bool $whole ): void {
		$status = (string) $row['status'];
		$tones  = array(
			WPCPM_Sponsors_Index::STATUS_APPROVED => 'green',
			WPCPM_Sponsors::STATUS_ADDED          => 'amber',
		);
		$facts  = WPCPM_UI::tag( '' !== $status ? $status : __( 'No status', 'wpcredits-program-manager' ), isset( $tones[ $status ] ) ? $tones[ $status ] : '' );

		if ( ! $whole ) {
			$back = sprintf( ' <a href="%1$s">%2$s</a>', esc_url( (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Sponsors_View::VIEW ) ), esc_html__( 'Back to All sponsors', 'wpcredits-program-manager' ) );

			self::head( $frame, self::name( $key, $row ), '', '<p class="wpcpm-head__facts">' . $facts . $back . '</p>', null );

			return;
		}

		$facts .= ! empty( $row['test'] ) ? ' ' . WPCPM_UI::tag( __( 'Test sponsor', 'wpcredits-program-manager' ), 'blue' ) : '';
		$site   = esc_url( (string) $row['website'] );
		$facts .= '' !== $site ? sprintf( ' <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', $site, WPCPM_UI::breakable( (string) preg_replace( '#^https?://(www\.)?|/$#i', '', (string) $row['website'] ) ) ) : '';

		$dashboard = (string) WPCPM_Sponsors::dashboard_link( $key );
		$buttons   = array();

		if ( '' !== $dashboard ) {
			$buttons[] = WPCPM_UI::button(
				array(
					'label' => __( 'See the Sponsor Dashboard', 'wpcredits-program-manager' ),
					'kind'  => 'secondary',
					'href'  => $dashboard,
					'side'  => 'front',
				)
			);
		}

		self::head( $frame, self::name( $key, $row ), self::waiting_line( $key ), '<p class="wpcpm-head__facts">' . $facts . '</p>', $buttons );
	}

	/**
	 * What of one company waits for an Administrator, each a link to the card on Overview that decides it.
	 *
	 * @param string $key The company's key.
	 * @return string Markup of words and links, for `wp_kses()`.
	 */
	private static function waiting_line( string $key ): string {
		$links = array();

		foreach ( self::waiting( $key ) as $card => $said ) {
			$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) WPCPM_Administrators_Dashboard::card_url( $card ) ), esc_html( $said ) );
		}

		return array() === $links
			? esc_html__( 'Nothing from this company waits for you.', 'wpcredits-program-manager' )
			/* translators: %s: what waits, such as "1 offer, 2 posts", each a link to where it is decided. */
			: sprintf( esc_html__( 'Waiting for you: %s.', 'wpcredits-program-manager' ), implode( ', ', $links ) );
	}

	/**
	 * How many of each kind wait, read from the lists the cards on Overview draw, so both pages say the same number.
	 *
	 * @param string $key The company's key.
	 * @return array<string, string> Card => how many, in words.
	 */
	private static function waiting( string $key ): array {
		$is     = static function ( string $field ) use ( $key ) {
			return static function ( $one ) use ( $field, $key ) {
				return is_array( $one ) && isset( $one[ $field ] ) && $key === (string) $one[ $field ];
			};
		};
		$posts  = count( array_filter( WPCPM_Sponsor_Posts::pending_all( 200 ), $is( 'record' ) ) );
		$offers = count( array_filter( WPCPM_Sponsor_Offers::waiting(), $is( 'sponsor' ) ) );
		$events = 0;

		if ( class_exists( 'WPCPM_Sponsor_Event_Queue' ) && WPCPM_Sponsor_Event_Queue::shown() ) {
			foreach ( WPCPM_Sponsor_Event::waiting() as $event ) {
				$events += (string) WPCPM_Sponsor_Event::sponsor_of( $event ) === $key ? 1 : 0;
			}
		}

		$signed  = WPCPM_Sponsor_Agreement::summary( $key )['pending_id'] > 0 ? 1 : 0;
		$reports = count( array_filter( WPCPM_Sponsor_Report::due(), $is( 'sponsor' ) ) );

		foreach ( WPCPM_Sponsor_Report::queue() as $report ) {
			$reports += WPCPM_Sponsor_Report::sponsor_of( $report ) === $key ? 1 : 0;
		}

		return array_filter(
			array(
				/* translators: %s: how many posts. */
				'sponsor-posts'         => $posts > 0 ? sprintf( _n( '%s post', '%s posts', $posts, 'wpcredits-program-manager' ), number_format_i18n( $posts ) ) : '',
				/* translators: %s: how many offers. */
				'sponsor-offers-review' => $offers > 0 ? sprintf( _n( '%s offer', '%s offers', $offers, 'wpcredits-program-manager' ), number_format_i18n( $offers ) ) : '',
				/* translators: %s: how many events. */
				'sponsor-events'        => $events > 0 ? sprintf( _n( '%s event', '%s events', $events, 'wpcredits-program-manager' ), number_format_i18n( $events ) ) : '',
				'sponsor-agreements'    => $signed > 0 ? __( 'an agreement', 'wpcredits-program-manager' ) : '',
				/* translators: %s: how many reports. */
				'sponsor-reports'       => $reports > 0 ? sprintf( _n( '%s report', '%s reports', $reports, 'wpcredits-program-manager' ), number_format_i18n( $reports ) ) : '',
			)
		);
	}

	/*
	 * ---- what can be done now ----------------------------------------------------
	 */

	/**
	 * What can be done for the company now, first on its Overview: its account, its agreement, an offer. What does
	 * not fit says why, and links to what would change that.
	 *
	 * @param string $key     The company's key.
	 * @param array  $row     Its record.
	 * @param array  $members Its accounts.
	 * @param array  $offers  Its offers.
	 */
	private static function now( string $key, array $row, array $members, array $offers ): void {
		self::open( 'sponsor-now', __( 'What you can do now', 'wpcredits-program-manager' ) );
		echo '<ul class="wpcpm-sponsor-now" role="list">';
		self::now_account( $key, $row, $members );
		self::now_agreement( $key );
		self::now_offer( $key, $row, $offers );
		echo '</ul></article>';
	}

	/**
	 * One line of what can be done: its name, what stands and what a press does, and the button or the link.
	 *
	 * @param string $name  What it is about.
	 * @param string $words What stands, and what happens next.
	 * @param string $act   The button, escaped markup, or ''.
	 */
	private static function now_line( string $name, string $words, string $act ): void {
		$said = WPCPM_UI::heading( $name, 'h3' ) . WPCPM_UI::intro( $words );
		$act  = '' !== $act ? '<div class="wpcpm-sponsor-now__act">' . $act . '</div>' : '';

		echo '<li class="wpcpm-sponsor-now__line"><div class="wpcpm-sponsor-now__words">' . $said . '</div>' . $act . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Its account: made from the contact address, invited, or why neither can be done yet.
	 *
	 * @param string $key     The company's key.
	 * @param array  $row     Its record.
	 * @param array  $members Its accounts.
	 */
	private static function now_account( string $key, array $row, array $members ): void {
		$name = __( 'Account', 'wpcredits-program-manager' );

		if ( array() !== $members ) {
			$never = array_filter(
				WPCPM_Invites::facts( self::ids( $members ) ),
				static function ( $fact ) {
					return $fact['invited'] <= 0 && ! $fact['waits'];
				}
			);
			$count = count( $members );
			/* translators: %s: how many accounts act for the sponsor. */
			$has = sprintf( _n( '%s account acts for this company.', '%s accounts act for this company.', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );

			if ( 1 === count( $never ) ) {
				$fact = reset( $never );
				self::now_line(
					$name,
					/* translators: 1: a sentence with how many accounts act for the sponsor, 2: a person's name. */
					sprintf( __( '%1$s %2$s has not been sent an invitation yet. It is an email with a link to set a password.', 'wpcredits-program-manager' ), $has, $fact['user']->display_name ),
					self::invite_form( $key, $fact, 'sponsor-now', 'primary' )
				);

				return;
			}

			$more = WPCPM_Sponsors_Index::STATUS_APPROVED === $row['status']
				? __( 'Add another person, or see when each was invited and last seen, under Accounts.', 'wpcredits-program-manager' )
				: __( 'See when each was invited and last seen, under Accounts.', 'wpcredits-program-manager' );

			self::now_line(
				$name,
				array() === $never
					? $has . ' ' . $more
					/* translators: 1: a sentence with how many accounts act for the sponsor, 2: how many of them were never invited. */
					: sprintf( _n( '%1$s %2$s has not been sent an invitation yet.', '%1$s %2$s have not been sent an invitation yet.', count( $never ), 'wpcredits-program-manager' ), $has, number_format_i18n( count( $never ) ) ),
				self::part_link( $key, __( 'See the accounts', 'wpcredits-program-manager' ), 'sponsor-people' )
			);

			return;
		}

		$first = self::first_account( $key, $row );
		self::now_line( $name, $first[0], $first[1] );
	}

	/**
	 * What a company with no account can be given now, or why it cannot be given one yet, with the press or the link for it.
	 *
	 * @param string $key The company's key.
	 * @param array  $row Its record.
	 * @return string[] The sentence, not escaped, and the press or the link, escaped markup.
	 */
	private static function first_account( string $key, array $row ): array {
		if ( WPCPM_Sponsors_Index::STATUS_APPROVED !== $row['status'] ) {
			return array( __( 'No account yet. Only an Approved sponsor can be given one. Set its status to Approved first.', 'wpcredits-program-manager' ), self::status_link( $key ) );
		}

		$work = array_column( WPCPM_Sponsors::provision_worklist(), null, 'id' );
		$one  = isset( $work[ $key ] ) ? $work[ $key ] : array(
			'reason'   => 'no-email',
			'existing' => false,
			'contact'  => '',
		);

		if ( 'no-email' === $one['reason'] ) {
			return array( __( 'No account yet. Its record has no contact address, so there is nowhere to send an invitation.', 'wpcredits-program-manager' ), self::part_link( $key, __( 'Add a contact address', 'wpcredits-program-manager' ), 'record-contact-email' ) );
		}

		if ( 'admin' === $one['reason'] ) {
			return array( __( 'No account yet. Its contact address belongs to an Administrator, who already sees every sponsor. Give the record the company\'s own address.', 'wpcredits-program-manager' ), self::part_link( $key, __( 'Change the contact address', 'wpcredits-program-manager' ), 'record-contact-email' ) );
		}

		return array(
			sprintf(
				$one['existing']
					/* translators: %s: the contact address, most of it hidden. */
					? __( 'No account yet. An account already uses the contact address, %s. Create account attaches it to this company, and emails it an invitation if it never had one.', 'wpcredits-program-manager' )
					/* translators: %s: the contact address, most of it hidden. */
					: __( 'No account yet. Create account makes one at the contact address, %s, and emails its invitation there. A first offer is made with it, as a draft.', 'wpcredits-program-manager' ),
				$one['contact']
			),
			self::form(
				array(
					'action' => WPCPM_Sponsors::ACTION_PROVISION,
					'nonce'  => WPCPM_Sponsors::ACTION_PROVISION . '_' . $key,
					'key'    => $key,
					'part'   => 'sponsor-now',
					'busy'   => __( 'Creating', 'wpcredits-program-manager' ),
					'fields' => array( WPCPM_Sponsors::ARG_SPONSOR => $key ),
				),
				WPCPM_UI::button(
					array(
						'label' => __( 'Create account', 'wpcredits-program-manager' ),
						'kind'  => 'primary',
						'type'  => 'submit',
						'side'  => 'front',
					)
				)
			),
		);
	}

	/**
	 * Its agreement: recorded, read, or reinstated, each in the part or on the card that does it.
	 *
	 * @param string $key The company's key.
	 */
	private static function now_agreement( string $key ): void {
		$name    = __( 'Agreement', 'wpcredits-program-manager' );
		$summary = WPCPM_Sponsor_Agreement::summary( $key );

		if ( $summary['pending_id'] > 0 ) {
			self::now_line(
				$name,
				__( 'The company sent a signed agreement. It waits for you to read it.', 'wpcredits-program-manager' ),
				WPCPM_UI::button(
					array(
						'label' => __( 'Read the agreement', 'wpcredits-program-manager' ),
						'kind'  => 'secondary',
						'href'  => (string) WPCPM_Administrators_Dashboard::card_url( 'sponsor-agreements', 'wpcpm-sponsor-agreement-' . (int) $summary['pending_id'] ),
						'side'  => 'front',
					)
				)
			);

			return;
		}

		if ( (int) $summary['agreement_id'] > 0 ) {
			self::now_line( $name, self::agreement_said( $summary ), self::part_link( $key, __( 'See the agreement', 'wpcredits-program-manager' ), 'sponsor-agreement' ) );

			return;
		}

		if ( WPCPM_Sponsor_Agreement::SUMMARY_REVOKED === $summary['state'] ) {
			self::now_line( $name, self::agreement_said( $summary ) . ' ' . __( 'It can be brought back.', 'wpcredits-program-manager' ), self::part_link( $key, __( 'Reinstate it', 'wpcredits-program-manager' ), 'sponsor-agreement' ) );

			return;
		}

		self::now_line( $name, __( 'No agreement is in force. One is optional. When the program holds a signed copy in its Drive, record it here.', 'wpcredits-program-manager' ), self::part_link( $key, __( 'Record an agreement', 'wpcredits-program-manager' ), 'sponsor-agreement' ) );
	}

	/**
	 * An offer: written on the Sponsor Dashboard as the company, which holds the one form for it.
	 *
	 * @param string $key    The company's key.
	 * @param array  $row    Its record.
	 * @param array  $offers Its offers.
	 */
	private static function now_offer( string $key, array $row, array $offers ): void {
		$name = __( 'Offer', 'wpcredits-program-manager' );

		if ( WPCPM_Sponsors_Index::STATUS_APPROVED !== $row['status'] ) {
			self::now_line( $name, self::not_approved(), self::status_link( $key ) );

			return;
		}

		$count = count( $offers );
		$held  = $count > 0
			/* translators: %s: how many offers the sponsor has. */
			? sprintf( _n( 'It has %s offer.', 'It has %s offers.', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) )
			: __( 'It has no offer yet.', 'wpcredits-program-manager' );

		self::now_line( $name, $held . ' ' . self::offer_where(), self::offer_link( $key ) );
	}

	/**
	 * Why no offer can be written for a company that is not Approved.
	 *
	 * @return string
	 */
	private static function not_approved(): string {
		return __( 'Students see the offers of Approved sponsors only. Set its status to Approved first.', 'wpcredits-program-manager' );
	}

	/**
	 * Where an offer is written, said beside the link to it.
	 *
	 * @return string
	 */
	private static function offer_where(): string {
		return __( 'You write one on its Sponsor Dashboard, in the form the company uses. Nobody is emailed.', 'wpcredits-program-manager' );
	}

	/**
	 * The link that opens a new offer's form on the Sponsor Dashboard, as the company.
	 *
	 * @param string $key The company's key.
	 * @return string Escaped markup; '' while that dashboard has no page.
	 */
	private static function offer_link( string $key ): string {
		$url = (string) WPCPM_Sponsors_Dashboard::card_url( 'offers', $key, WPCPM_Sponsor_Offers::NEW_ID );

		return '' === $url ? '' : WPCPM_UI::button(
			array(
				'label' => __( 'Write an offer', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => $url,
				'side'  => 'front',
			)
		);
	}

	/*
	 * ---- its people --------------------------------------------------------------
	 */

	/**
	 * Its accounts: who acts for the company, when each was invited and last seen, and what can be done with each; the form that
	 * adds a person, the first one too; and whether they may write posts.
	 *
	 * @param string $key     The company's key.
	 * @param array  $row     Its record.
	 * @param array  $members Its accounts.
	 */
	private static function people( string $key, array $row, array $members ): void {
		self::open( 'sponsor-people', __( 'Accounts', 'wpcredits-program-manager' ) );

		$approved = WPCPM_Sponsors_Index::STATUS_APPROVED === $row['status'];

		if ( array() !== $members ) {
			self::people_table( $key, $members );
		} else {
			$says = $approved && array() === WPCPM_Sponsor_Offers::offers_of( $key )
				? __( 'No account yet. The first account brings a first offer, as a draft.', 'wpcredits-program-manager' )
				: __( 'No account yet.', 'wpcredits-program-manager' );
			echo WPCPM_UI::intro( $says ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( ! $approved ) {
			$markup = WPCPM_UI::intro( __( 'This sponsor is not Approved, so nobody can be added to it and its posting cannot be switched.', 'wpcredits-program-manager' ), 'muted' )
				. WPCPM_UI::actions( array( self::status_link( $key ) ) );
			echo $markup . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return;
		}

		self::add_person( $key, array() === $members ? self::from_record( $row ) : array() );
		self::posting( $key, count( $members ) );
		echo '</article>';
	}

	/**
	 * The accounts, one a row.
	 *
	 * @param string $key     The company's key.
	 * @param array  $members Its accounts.
	 */
	private static function people_table( string $key, array $members ): void {
		$person  = array(
			'key'    => 'person',
			'label'  => __( 'Account', 'wpcredits-program-manager' ),
			'header' => 'row',
		);
		$invited = array(
			'key'   => 'invited',
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$seen    = array(
			'key'   => 'seen',
			'label' => __( 'Last seen', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$action  = array(
			'key'  => 'action',
			'kind' => 'action',
		);
		$ids     = self::ids( $members );
		$facts   = WPCPM_Invites::facts( $ids );
		$visits  = WPCPM_Mentor_Engagement::last_seen( $ids );
		$out     = WPCPM_UI::table_open( array( $person, $invited, $seen, $action ), array( 'caption' => __( 'Accounts', 'wpcredits-program-manager' ) ) );

		foreach ( $facts as $id => $fact ) {
			$user = $fact['user'];
			$day  = WPCPM_Dates::day( isset( $visits[ $id ] ) ? (int) $visits[ $id ] : 0 );
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $person, WPCPM_UI::breakable( (string) $user->display_name ) . WPCPM_UI::cell_sub( '', WPCPM_UI::breakable( (string) $user->user_email ) ) )
				. WPCPM_UI::cell( $invited, WPCPM_Invites::words( $fact ) )
				. WPCPM_UI::cell( $seen, '' !== $day ? WPCPM_UI::whole( $day ) : esc_html__( 'Never', 'wpcredits-program-manager' ) )
				. WPCPM_UI::cell( $action, WPCPM_UI::actions( array( self::invite_form( $key, $fact, 'sponsor-people', 'quiet' ), self::remove_form( $key, $user ) ) ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The button that emails one account its invitation, or a new one. Its handler reads the account from the address, as the
	 * accounts lists send it.
	 *
	 * @param string $key  The company's key.
	 * @param array  $fact The account's invitation, as `WPCPM_Invites::facts()` gives it.
	 * @param string $part The part the button stands in.
	 * @param string $kind The button's kind.
	 * @return string Escaped markup.
	 */
	private static function invite_form( string $key, array $fact, string $part, string $kind ): string {
		$user = $fact['user'];

		return self::form(
			array(
				'action'  => WPCPM_Sponsors::ACTION_INVITE,
				'nonce'   => WPCPM_Sponsors::ACTION_INVITE . '_' . (int) $user->ID,
				'key'     => $key,
				'part'    => $part,
				'busy'    => __( 'Sending', 'wpcredits-program-manager' ),
				'query'   => array( 'user' => (int) $user->ID ),
				'confirm' => sprintf(
					$fact['invited'] > 0
						/* translators: %s: a person's name. */
						? __( 'Send %s a new invitation? The link in the earlier one stops working.', 'wpcredits-program-manager' )
						/* translators: %s: a person's name. */
						: __( 'Send %s an email with a link to set a password?', 'wpcredits-program-manager' ),
					(string) $user->display_name
				),
			),
			WPCPM_UI::button(
				array(
					'label'   => WPCPM_Invites::act( $fact ),
					'kind'    => $kind,
					'type'    => 'submit',
					'context' => (string) $user->display_name,
					'side'    => 'front',
				)
			)
		);
	}

	/**
	 * The button that takes one account off the company.
	 *
	 * @param string  $key  The company's key.
	 * @param WP_User $user The account.
	 * @return string Escaped markup.
	 */
	private static function remove_form( string $key, WP_User $user ): string {
		return self::form(
			array(
				'action'  => WPCPM_Sponsors::ACTION_MEMBERS,
				'nonce'   => WPCPM_Sponsors::ACTION_MEMBERS,
				'key'     => $key,
				'part'    => 'sponsor-people',
				'busy'    => __( 'Removing', 'wpcredits-program-manager' ),
				'confirm' => WPCPM_Sponsors::remove_question( (int) $user->ID, $key ),
				'fields'  => array(
					WPCPM_Sponsors::ARG_SPONSOR => $key,
					'wpcpm_op'                  => 'detach',
					'wpcpm_user'                => (string) (int) $user->ID,
				),
			),
			WPCPM_UI::button(
				array(
					'label'   => __( 'Remove', 'wpcredits-program-manager' ),
					'kind'    => 'quiet-danger',
					'type'    => 'submit',
					'context' => (string) $user->display_name,
					'side'    => 'front',
				)
			)
		);
	}

	/**
	 * The person a company's record names, as the boxes of its first account are filled in: nobody where the record has no
	 * address an account can be made at, or an Administrator's, who cannot be added.
	 *
	 * @param array $row The company's record.
	 * @return string[] `name` and `email`, each as the value of a box, or nothing.
	 */
	private static function from_record( array $row ): array {
		$email = WPCPM_Sponsors::contact_address( $row );
		$user  = is_email( $email ) ? get_user_by( 'email', $email ) : false;

		if ( ! is_email( $email ) || ( $user instanceof WP_User && WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_ADMIN ) ) ) {
			return array();
		}

		return array(
			'name'  => WPCPM_Sponsors::box_value( 'contact_person', $row, array() ),
			'email' => WPCPM_Typed_Text::kept_attr( $email ),
		);
	}

	/**
	 * Add this person: the one form for everybody, whether or not the address has an account (`WPCPM_Sponsor_Person`). What a
	 * press does in either case is said before it. What a refused press typed comes back once, before what the record names.
	 *
	 * @param string   $key    The company's key.
	 * @param string[] $filled The boxes as the record fills them in, `name` and `email`, or nothing.
	 */
	private static function add_person( string $key, array $filled ): void {
		$kept  = WPCPM_Flash::kept( WPCPM_Sponsors::attach_form( $key ) );
		$typed = array_map( array( 'WPCPM_Typed_Text', 'kept_attr' ), array_filter( $kept['values'], 'is_string' ) );
		$says  = __( 'If the address has an account, the person joins this company and the account keeps its name. They are emailed an invitation only if they never had one. If the address has none, the site makes the account and emails an invitation with a link to set a password.', 'wpcredits-program-manager' );
		$boxes = array() !== $typed ? $typed : $filled;

		echo WPCPM_UI::heading( __( 'Add a person', 'wpcredits-program-manager' ), 'h3' ) . WPCPM_UI::intro( $says, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( array() === $typed && array() !== $filled ) {
			$from = '' !== $filled['name']
				? __( 'The contact person and the contact address from the record are filled in below.', 'wpcredits-program-manager' )
				: __( 'The contact address from the record is filled in below.', 'wpcredits-program-manager' );
			echo WPCPM_UI::intro( $from, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		$markup = self::form(
			array(
				'action' => WPCPM_Sponsors::ACTION_MEMBERS,
				'nonce'  => WPCPM_Sponsors::ACTION_MEMBERS,
				'key'    => $key,
				'part'   => 'sponsor-people',
				'busy'   => __( 'Adding', 'wpcredits-program-manager' ),
				'fields' => array(
					WPCPM_Sponsors::ARG_SPONSOR => $key,
					'wpcpm_op'                  => 'add',
				),
			),
			self::row(
				array(
					WPCPM_UI::field(
						array(
							'id'      => 'wpcpm-person-name',
							'name'    => 'wpcpm_person_name',
							'label'   => __( 'Name', 'wpcredits-program-manager' ),
							'value'   => $boxes['name'] ?? '',
							'hint'    => __( 'For a new account only.', 'wpcredits-program-manager' ),
							'problem' => (string) ( $kept['problems']['name'] ?? '' ),
							'attrs'   => array( 'autocomplete' => 'off' ),
						)
					),
					WPCPM_UI::field(
						array(
							'id'      => 'wpcpm-person-email',
							'name'    => 'wpcpm_person_email',
							'label'   => __( 'Email address', 'wpcredits-program-manager' ),
							'type'    => 'email',
							'need'    => 'required',
							'value'   => $boxes['email'] ?? '',
							'problem' => (string) ( $kept['problems']['email'] ?? '' ),
							'attrs'   => array( 'autocomplete' => 'off' ),
						)
					),
				),
				'halves'
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Add this person', 'wpcredits-program-manager' ),
							'kind'  => 'secondary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Whether the company's accounts may write posts, and the button that switches it for all of them at once.
	 *
	 * @param string $key   The company's key.
	 * @param int    $count How many accounts it has.
	 */
	private static function posting( string $key, int $count ): void {
		$on = WPCPM_Sponsor_Posts::posting_enabled( $key );

		if ( ! $on ) {
			$says = __( 'Posting is off for this sponsor.', 'wpcredits-program-manager' );
		} elseif ( 0 === $count ) {
			$says = __( 'Posting is on. The company has no account yet, so nobody can write a post.', 'wpcredits-program-manager' );
		} else {
			$says = sprintf(
				/* translators: %s: how many accounts. */
				_n( 'Posting is on: %s account can write posts in wp-admin; an Administrator publishes them.', 'Posting is on: %s accounts can write posts in wp-admin; an Administrator publishes them.', $count, 'wpcredits-program-manager' ),
				number_format_i18n( $count )
			);
		}

		echo WPCPM_UI::heading( __( 'Posts', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		echo WPCPM_UI::intro( $says, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		$markup = self::form(
			array(
				'action' => WPCPM_Sponsor_Posts::ACTION_FLAGS,
				'nonce'  => WPCPM_Sponsor_Posts::ACTION_FLAGS . '_' . $key,
				'key'    => $key,
				'part'   => 'sponsor-people',
				'busy'   => __( 'Switching', 'wpcredits-program-manager' ),
				'fields' => array(
					WPCPM_Sponsors::ARG_SPONSOR => $key,
					'wpcpm_on'                  => $on ? '0' : '1',
				),
			),
			WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => $on ? __( 'Turn posting off', 'wpcredits-program-manager' ) : __( 'Turn posting on', 'wpcredits-program-manager' ),
							'kind'  => 'secondary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/*
	 * ---- its agreement -----------------------------------------------------------
	 */

	/**
	 * A line that is one link.
	 *
	 * @param string $href  Where it goes.
	 * @param string $words Its words.
	 * @param bool   $away  Whether it leaves the site, in a new tab.
	 */
	private static function link_line( string $href, string $words, bool $away = false ): void {
		$link = sprintf( '<a href="%1$s"%2$s>%3$s</a>', esc_url( $href ), $away ? ' target="_blank" rel="noopener noreferrer"' : '', esc_html( $words ) );

		echo WPCPM_UI::intro( '', '', '', $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * Its agreement: how it stands, and the one thing that can be done with it: record a signed copy, take it out of force, or
	 * reinstate it.
	 *
	 * @param string $key The company's key.
	 */
	private static function agreement( string $key ): void {
		$summary = WPCPM_Sponsor_Agreement::summary( $key );

		self::open( 'sponsor-agreement', __( 'Agreement', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::intro( self::agreement_said( $summary ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( $summary['pending_id'] > 0 ) {
			self::link_line( (string) WPCPM_Administrators_Dashboard::card_url( 'sponsor-agreements', 'wpcpm-sponsor-agreement-' . (int) $summary['pending_id'] ), __( 'Read the one that waits', 'wpcredits-program-manager' ) );
		}

		if ( (int) $summary['agreement_id'] > 0 ) {
			$copy = (string) $summary['drive_url'];
			$file = (string) WPCPM_Sponsor_Agreement::download_url( (int) $summary['agreement_id'] );

			if ( '' !== $copy ) {
				self::link_line( $copy, __( 'Open the signed copy', 'wpcredits-program-manager' ), true );
			} elseif ( '' !== $file ) {
				self::link_line( $file, __( 'Download the signed agreement', 'wpcredits-program-manager' ) );
			}

			self::agreement_revoke( $key, (int) $summary['agreement_id'] );
		} elseif ( WPCPM_Sponsor_Agreement::SUMMARY_REVOKED === $summary['state'] ) {
			self::agreement_reinstate( $key );
		} else {
			self::agreement_on_file( $key );
		}

		echo '</article>';
	}

	/**
	 * How the agreement stands, in one sentence.
	 *
	 * @param array $summary As `WPCPM_Sponsor_Agreement::summary()` gives it.
	 * @return string
	 */
	private static function agreement_said( array $summary ): string {
		$since = WPCPM_Dates::day( (string) $summary['accepted_at'] );

		switch ( (string) $summary['state'] ) {
			case WPCPM_Sponsor_Agreement::SUMMARY_SUBMITTED:
				return __( 'The company sent a signed agreement, and it waits to be read.', 'wpcredits-program-manager' );
			case WPCPM_Sponsor_Agreement::SUMMARY_RETURNED:
				return __( 'The last document was returned to the company. The next one comes from its Sponsor Dashboard.', 'wpcredits-program-manager' );
			case WPCPM_Sponsor_Agreement::SUMMARY_REVOKED:
				return __( 'The accepted agreement was taken out of force.', 'wpcredits-program-manager' );
			case WPCPM_Sponsor_Agreement::SUMMARY_ACCEPTED:
				return '' === $since
					? __( 'An agreement is in force.', 'wpcredits-program-manager' )
					/* translators: %s: the day the agreement was accepted. */
					: sprintf( __( 'An agreement is in force since %s.', 'wpcredits-program-manager' ), $since );
			case WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE:
				return __( 'An agreement is in force. The program holds a signed copy, recorded by hand.', 'wpcredits-program-manager' );
		}

		return __( 'Nothing on file. An agreement is optional: the Sponsor Dashboard, offers and codes work without one.', 'wpcredits-program-manager' );
	}

	/**
	 * Record a signed copy the program holds in its Drive.
	 *
	 * @param string $key The company's key.
	 */
	private static function agreement_on_file( string $key ): void {
		$kept  = WPCPM_Flash::kept( WPCPM_Sponsor_Agreement::on_file_form( $key ) );
		$typed = static function ( string $field ) use ( $kept ) {
			return isset( $kept['values'][ $field ] ) && is_string( $kept['values'][ $field ] ) ? $kept['values'][ $field ] : '';
		};

		echo WPCPM_UI::heading( __( 'Record a signed copy', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		$markup = self::form(
			array(
				'action' => WPCPM_Sponsor_Agreement::ACTION_ON_FILE,
				'nonce'  => WPCPM_Sponsor_Agreement::ACTION_ON_FILE . '_' . $key,
				'key'    => $key,
				'part'   => 'sponsor-agreement',
				'busy'   => __( 'Recording', 'wpcredits-program-manager' ),
				'fields' => array( 'wpcpm_sponsor' => $key ),
			),
			self::row(
				array(
					WPCPM_UI::field(
						array(
							'id'    => 'wpcpm-agreement-drive',
							'name'  => WPCPM_Sponsor_Agreement::FIELD_DRIVE,
							'label' => __( 'Link to the signed copy in the program\'s Drive folder', 'wpcredits-program-manager' ),
							'type'  => 'url',
							'need'  => 'required',
							'value' => WPCPM_Typed_Text::kept_attr( $typed( 'drive' ) ),
							'attrs' => array( 'placeholder' => 'https://drive.google.com/...' ),
						)
					),
					WPCPM_UI::field(
						array(
							'id'    => 'wpcpm-agreement-signed',
							'name'  => WPCPM_Sponsor_Agreement::FIELD_SIGNED_ON,
							'label' => __( 'The day it was signed', 'wpcredits-program-manager' ),
							'type'  => 'date',
							'need'  => 'optional',
							'value' => $typed( 'signed' ),
						)
					),
				),
				'wide-first'
			) . WPCPM_UI::intro( __( 'It is in force at once. Nobody is emailed.', 'wpcredits-program-manager' ) ) . WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Record it as on file', 'wpcredits-program-manager' ),
							'kind'  => 'secondary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Take the agreement out of force, with a note the company is emailed.
	 *
	 * @param string $key  The company's key.
	 * @param int    $post The document in force.
	 */
	private static function agreement_revoke( string $key, int $post ): void {
		$kept = WPCPM_Sponsor_Agreement::kept_revoke_note( $post );

		echo WPCPM_UI::heading( __( 'Take it out of force', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		$markup = self::form(
			array(
				'action'  => WPCPM_Sponsor_Agreement::ACTION_REVOKE,
				'nonce'   => WPCPM_Sponsor_Agreement::ACTION_REVOKE . '_' . $post,
				'key'     => $key,
				'part'    => 'sponsor-agreement',
				'busy'    => __( 'Revoking', 'wpcredits-program-manager' ),
				'confirm' => WPCPM_Sponsor_Agreement::revoke_question( $post ),
				'fields'  => array( WPCPM_Sponsor_Agreement::FIELD_POST => (string) $post ),
			),
			WPCPM_UI::field(
				array(
					'id'    => 'wpcpm-agreement-note',
					'name'  => WPCPM_Sponsor_Agreement::FIELD_NOTE,
					'label' => __( 'Why it is out of force', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
					'rows'  => 4,
					'need'  => 'required',
					'value' => is_string( $kept ) ? $kept : '',
					'hint'  => __( 'Write it in your own words. This is emailed to everybody at the company exactly as you write it. Nothing about their dashboard changes.', 'wpcredits-program-manager' ),
					'attrs' => array(
						'minlength' => WPCPM_Sponsor_Agreement::MIN_NOTE,
						'maxlength' => WPCPM_Sponsor_Agreement::MAX_NOTE,
					),
				)
			) . WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Take it out of force', 'wpcredits-program-manager' ),
							'kind'  => 'danger',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Bring back the last agreement taken out of force.
	 *
	 * @param string $key The company's key.
	 */
	private static function agreement_reinstate( string $key ): void {
		$latest = 0;

		foreach ( WPCPM_Sponsor_Agreement::posts_for( $key ) as $post ) {
			if ( WPCPM_Sponsor_Agreement::STATE_REVOKED === (string) get_post_meta( $post->ID, WPCPM_Sponsor_Agreement::META_STATE, true ) ) {
				$latest = (int) $post->ID;
				break;
			}
		}

		if ( $latest < 1 ) {
			return;
		}

		$markup = self::form(
			array(
				'action'  => WPCPM_Sponsor_Agreement::ACTION_REINSTATE,
				'nonce'   => WPCPM_Sponsor_Agreement::ACTION_REINSTATE . '_' . $latest,
				'key'     => $key,
				'part'    => 'sponsor-agreement',
				'busy'    => __( 'Reinstating', 'wpcredits-program-manager' ),
				'confirm' => WPCPM_Sponsor_Agreement::reinstate_question(),
				'fields'  => array( WPCPM_Sponsor_Agreement::FIELD_POST => (string) $latest ),
			),
			WPCPM_UI::intro( __( 'It is in force again from the press. Everybody at the company is emailed.', 'wpcredits-program-manager' ) ) . WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Reinstate', 'wpcredits-program-manager' ),
							'kind'  => 'secondary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/*
	 * ---- its reports, what it wrote and its offers -------------------------------
	 */

	/**
	 * Its yearly reports, each a link to its editor, and the form that drafts one.
	 *
	 * @param string $key The company's key.
	 * @param array  $row Its record.
	 */
	private static function reports( string $key, array $row ): void {
		self::open( 'sponsor-reports', __( 'Reports', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::intro( __( 'One report for each term: the twelve months that end on the term\'s last day. The daily run drafts it the day after. The company reads it once you mark it final.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		$reports = WPCPM_Sponsor_Report::reports_of( $key );

		if ( array() === $reports ) {
			echo WPCPM_UI::list_empty( __( 'No report yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		} else {
			$report = array(
				'key'    => 'report',
				'label'  => __( 'Report', 'wpcredits-program-manager' ),
				'header' => 'row',
			);
			$stands = array(
				'key'   => 'state',
				'label' => __( 'State', 'wpcredits-program-manager' ),
			);
			$out    = WPCPM_UI::table_open( array( $report, $stands ), array( 'caption' => __( 'Reports', 'wpcredits-program-manager' ) ) );

			foreach ( $reports as $post ) {
				$out .= WPCPM_UI::row_open()
					. WPCPM_UI::cell( $report, sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::report_url( (int) $post->ID, $key ) ), WPCPM_UI::breakable( (string) $post->post_title ) ) )
					. WPCPM_UI::cell( $stands, esc_html( WPCPM_Sponsor_Report_Screen::standing( $post ) ) )
					. WPCPM_UI::row_close();
			}

			echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		$can = WPCPM_Sponsor_Report_Screen::can_draft( $row );

		if ( '' !== $can['due'] ) {
			echo WPCPM_UI::intro( $can['due'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( WPCPM_Sponsors_Index::STATUS_APPROVED !== $row['status'] ) {
			$markup = WPCPM_UI::intro( __( 'Reports are drafted for Approved sponsors only.', 'wpcredits-program-manager' ), 'muted' )
				. WPCPM_UI::actions( array( self::status_link( $key ) ) );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		} elseif ( ! $can['drafts'] ) {
			$markup = WPCPM_UI::intro( __( 'No report for this tier. The tier and the term are set in its record.', 'wpcredits-program-manager' ), 'muted' )
				. WPCPM_UI::actions( array( self::part_link( $key, __( 'Change the tier', 'wpcredits-program-manager' ), 'record-tier' ) ) );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		} else {
			self::draft_form( $key, $can['until'] );
		}

		echo '</article>';
	}

	/**
	 * Draft a report for a term that ends on a chosen day.
	 *
	 * @param string $key   The company's key.
	 * @param string $until The day its box opens with.
	 */
	private static function draft_form( string $key, string $until ): void {
		$kept  = WPCPM_Typed_Text::kept( WPCPM_Sponsor_Report_Screen::draft_form( $key ) );
		$until = isset( $kept['until'] ) && is_string( $kept['until'] ) ? $kept['until'] : $until;

		echo WPCPM_UI::heading( __( 'Draft a report now', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		$markup = self::form(
			array(
				'action' => WPCPM_Sponsor_Report_Screen::ACTION_DRAFT,
				'nonce'  => WPCPM_Sponsor_Report_Screen::ACTION_DRAFT . '_' . $key,
				'key'    => $key,
				'part'   => 'sponsor-reports',
				'busy'   => __( 'Drafting', 'wpcredits-program-manager' ),
				'fields' => array( WPCPM_Sponsor_Report_Screen::FIELD_RECORD => $key ),
			),
			self::row(
				array(
					WPCPM_UI::field(
						array(
							'id'    => 'wpcpm-report-until',
							'name'  => WPCPM_Sponsor_Report_Screen::FIELD_UNTIL,
							'label' => __( 'Last day of the term', 'wpcredits-program-manager' ),
							'type'  => 'date',
							'need'  => 'required',
							'value' => $until,
						)
					),
					WPCPM_UI::actions(
						array(
							WPCPM_UI::button(
								array(
									'label' => __( 'Draft a report', 'wpcredits-program-manager' ),
									'kind'  => 'secondary',
									'type'  => 'submit',
									'side'  => 'front',
								)
							),
						),
						__( 'It opens as a draft that only Administrators see. Nobody is emailed.', 'wpcredits-program-manager' )
					),
				),
				'wide-last'
			)
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Its record to read, side by side, with the way to change it. The people and the term are always here, also when they are
	 * not recorded; the rest only while it is, so a company added today has no rows of nothing.
	 *
	 * @param string $key The company's key.
	 * @param array  $row Its record.
	 */
	private static function facts( string $key, array $row ): void {
		$until    = WPCPM_Dates::day( (string) $row['tier_until'] );
		$managers = WPCPM_Sponsors::manager_choices( $row );
		$extra    = WPCPM_Sponsors::granted( $row );
		$is       = static function ( string $label, string $value, bool $wide = false ) {
			return array(
				'label' => $label,
				'value' => $value,
				'wide'  => $wide,
			);
		};

		if ( '' !== $until && WPCPM_Sponsor_Record_Form::term_over( $row ) ) {
			/* translators: %s: the day the term ended. */
			$until = sprintf( __( 'Ended on %s', 'wpcredits-program-manager' ), $until );
		}

		$facts = array(
			$is( __( 'Contact person', 'wpcredits-program-manager' ), WPCPM_Typed_Text::typed_text( (string) $row['contact_person'] ) ),
			$is( __( 'Assigned Administrator', 'wpcredits-program-manager' ), (string) ( $managers[ (string) $row['manager'] ] ?? '' ) ),
			$is( __( 'Contact email', 'wpcredits-program-manager' ), (string) $row['contact_email'] ) + array( 'long' => true ),
			$is( __( 'Type of product', 'wpcredits-program-manager' ), (string) $row['product_type'] ),
			$is( __( 'Tier', 'wpcredits-program-manager' ), WPCPM_Sponsor_Tiers::label( (string) $row['tier'] ) ),
			$is( __( 'Term ends', 'wpcredits-program-manager' ), $until ) + array( 'none' => __( 'No term', 'wpcredits-program-manager' ) ),
		);
		$more  = array(
			$is( __( 'Extra events this term', 'wpcredits-program-manager' ), $extra > 0 ? number_format_i18n( $extra ) : '' ),
			$is( __( 'Sponsored mentors', 'wpcredits-program-manager' ), implode( ', ', WPCPM_Sponsor_Record_Form::mentor_names( (array) $row['mentors'] ) ) ),
			$is( __( 'Sponsorship option', 'wpcredits-program-manager' ), (string) $row['option'] ),
			/* translators: what separates two values in a list of values that may hold commas. */
			$is( __( 'Would like to support', 'wpcredits-program-manager' ), implode( __( '; ', 'wpcredits-program-manager' ), array_map( 'strval', (array) $row['support'] ) ), true ),
			$is( __( 'What the sponsorship funds', 'wpcredits-program-manager' ), WPCPM_Typed_Text::typed_text( (string) $row['funded_line'] ), true ),
			$is( __( 'Notes for Administrators', 'wpcredits-program-manager' ), WPCPM_Typed_Text::typed_text( (string) $row['notes'] ), true ),
		);
		$held  = array_filter(
			$more,
			static function ( array $fact ) {
				return '' !== trim( $fact['value'] );
			}
		);

		self::open( 'sponsor-facts', __( 'Record', 'wpcredits-program-manager' ) );
		$markup = WPCPM_UI::facts( array_merge( $facts, array_values( $held ) ) )
			. WPCPM_UI::actions( array( self::part_link( $key, __( 'Change the record', 'wpcredits-program-manager' ), 'sponsor-record' ) ) );
		echo $markup . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Everything the company wrote to the program from its Sponsor Dashboard, the newest first: one closed line at the end of the
	 * Overview, which says how many there are and the day of the last. With nothing written it is a line with nothing to open.
	 *
	 * @param array $row Its record.
	 */
	private static function interests( array $row ): void {
		$lines = WPCPM_Sponsors::interest_lines( $row );
		$title = __( 'Messages to the program', 'wpcredits-program-manager' );

		if ( array() === $lines ) {
			printf(
				'<p class="wpcpm-sponsor-unsaid" id="wpcpm-sponsor-interests"><strong>%1$s</strong> %2$s</p>',
				esc_html( $title ),
				esc_html__( 'None yet. What the company sends from its Sponsor Dashboard is kept here.', 'wpcredits-program-manager' )
			);

			return;
		}

		$many = number_format_i18n( count( $lines ) );
		$last = WPCPM_Dates::day( $lines[0] );

		if ( '' !== $last ) {
			$many = sprintf(
				isset( $lines[1] )
					/* translators: 1: how many messages, 2 or more, 2: the day of the last one. */
					? __( '%1$s, the last on %2$s', 'wpcredits-program-manager' )
					/* translators: 1: the number 1, for one message, 2: its day. */
					: __( '%1$s, on %2$s', 'wpcredits-program-manager' ),
				$many,
				$last
			);
		}

		$out = WPCPM_UI::inner_open(
			array(
				'title'  => $title,
				'second' => $many,
				'id'     => 'wpcpm-sponsor-interests',
			)
		)
			. WPCPM_UI::intro( __( 'What the company sent from its Sponsor Dashboard, such as through Talk to your program contact, the newest first. Kept as it was sent.', 'wpcredits-program-manager' ), 'muted' )
			. '<ul class="wpcpm-sponsor-said" role="list">';

		foreach ( $lines as $line ) {
			// A line opens with its day, as the record keeps it; the reader gets it as every other day on the page.
			$day = WPCPM_Dates::day( $line );

			$out .= sprintf(
				'<li class="wpcpm-sponsor-said__line">%1$s<span>%2$s</span></li>',
				'' !== $day ? '<span class="wpcpm-sponsor-said__day">' . esc_html( $day ) . '</span> ' : '',
				esc_html( '' !== $day ? ltrim( substr( $line, 10 ), ' :' ) : $line )
			);
		}

		echo $out . '</ul>' . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in the parts.
	}

	/**
	 * Its offers, each a link to the offer's own page, with the first one made here for a company that has an account and none,
	 * and the way to write another.
	 *
	 * @param string $key     The company's key.
	 * @param array  $row     Its record.
	 * @param array  $members Its accounts.
	 * @param array  $offers  Its offers.
	 */
	private static function offers( string $key, array $row, array $members, array $offers ): void {
		self::open( 'sponsor-offers', __( 'Offers', 'wpcredits-program-manager' ) );

		if ( array() !== $offers ) {
			$offer  = array(
				'key'    => 'offer',
				'label'  => __( 'Offer', 'wpcredits-program-manager' ),
				'header' => 'row',
			);
			$stands = array(
				'key'   => 'state',
				'label' => __( 'State', 'wpcredits-program-manager' ),
			);
			$out    = WPCPM_UI::table_open( array( $offer, $stands ), array( 'caption' => __( 'Offers', 'wpcredits-program-manager' ) ) );

			foreach ( $offers as $one ) {
				$out .= WPCPM_UI::row_open()
					. WPCPM_UI::cell( $offer, sprintf( '<a href="%1$s">%2$s</a>', esc_url( WPCPM_Sponsor_Offers_View::url( (int) $one['id'] ) ), WPCPM_UI::breakable( (string) $one['title'] ) ) )
					. WPCPM_UI::cell( $stands, esc_html( WPCPM_Sponsor_Offers::state_label( $one['state'] ) ) )
					. WPCPM_UI::row_close();
			}

			echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		} else {
			echo WPCPM_UI::list_empty( __( 'No offer yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		}

		if ( array() === $offers && array() !== $members ) {
			$markup = self::form(
				array(
					'action' => WPCPM_Sponsors::ACTION_SEED,
					'nonce'  => WPCPM_Sponsors::ACTION_SEED . '_' . $key,
					'key'    => $key,
					'part'   => 'sponsor-offers',
					'busy'   => __( 'Creating', 'wpcredits-program-manager' ),
					'fields' => array( 'wpcpm_sponsor' => $key ),
				),
				WPCPM_UI::actions(
					array(
						WPCPM_UI::button(
							array(
								'label' => __( 'Create the first offer', 'wpcredits-program-manager' ),
								'kind'  => 'secondary',
								'type'  => 'submit',
								'side'  => 'front',
							)
						),
					),
					__( 'It is a draft under the company\'s name. The company completes it on its Sponsor Dashboard and sends it for review. Nobody is emailed.', 'wpcredits-program-manager' )
				)
			);
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		} elseif ( WPCPM_Sponsors_Index::STATUS_APPROVED !== $row['status'] ) {
			$markup = WPCPM_UI::intro( self::not_approved(), 'muted' )
				. WPCPM_UI::actions( array( self::status_link( $key ) ) );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		} elseif ( '' !== self::offer_link( $key ) ) {
			$markup = WPCPM_UI::actions( array( self::offer_link( $key ) ), self::offer_where() );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		echo '</article>';
	}

	/*
	 * ---- shared pieces -----------------------------------------------------------
	 */

	/**
	 * Open one part: its article, its heading, and what the last press made in it did.
	 *
	 * @param string $part  The part's id without `wpcpm-`.
	 * @param string $title Its heading.
	 */
	private static function open( string $part, string $title ): void {
		echo self::part_open( $part, $title, self::message( $part ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in part_open().
	}

	/**
	 * A part's opening markup, for the classes that draw one of the page's parts themselves.
	 *
	 * @param string $part    The part's id without `wpcpm-`.
	 * @param string $title   Its heading.
	 * @param string $message What the last press did, as `message()` gives it.
	 * @return string Escaped markup, up to the part's own `</article>`.
	 */
	public static function part_open( string $part, string $title, string $message ): string {
		return WPCPM_UI::item_open( 'wpcpm-sponsor-part', 'wpcpm-' . $part )
			. $message
			. WPCPM_UI::item_header(
				array(
					'level' => 'h2',
					'name'  => $title,
				)
			);
	}

	/**
	 * Fields that belong together, side by side in columns that fill the page's width, on the shared parts' row of fields. They
	 * stand in the order they are read in, share their top line, and go under one another on a phone.
	 *
	 * @param string[] $cells Each a field, or the form's button beside its one field, escaped markup.
	 * @param string   $shape `thirds`, `halves`, `whole` (one field as wide as the page), `wide-first` or `wide-last` (one of the
	 *                        two takes twice the room).
	 * @return string Escaped markup.
	 */
	public static function row( array $cells, string $shape = 'thirds' ): string {
		return '<div class="wpcpm-ui-fields wpcpm-sponsor-fields wpcpm-sponsor-fields--' . esc_attr( $shape ) . '">' . implode( '', $cells ) . '</div>';
	}

	/**
	 * A form of the page: its nonce, its action, and the part it comes back to.
	 *
	 * @param array  $args  action, nonce, key, part, busy; confirm (what it asks first), fields (hidden, name => value), report
	 *                      (the report whose editor it stands in), query (the address's own arguments), id, file (it sends one).
	 * @param string $inner Its boxes and its button, escaped markup.
	 * @return string Escaped markup.
	 */
	public static function form( array $args, string $inner ): string {
		$args = array_merge(
			array(
				'confirm' => '',
				'fields'  => array(),
				'report'  => 0,
				'query'   => array(),
				'id'      => '',
				'file'    => false,
			),
			$args
		);
		$to   = admin_url( 'admin-post.php' );
		$out  = sprintf(
			'<form method="post" action="%1$s"%2$s%3$s data-wpcpm-once data-wpcpm-busy="%4$s"%5$s>',
			esc_url( array() !== $args['query'] ? add_query_arg( $args['query'], $to ) : $to ),
			'' !== $args['id'] ? ' id="' . esc_attr( $args['id'] ) . '"' : '',
			$args['file'] ? ' enctype="multipart/form-data"' : '',
			esc_attr( $args['busy'] ),
			'' !== $args['confirm'] ? ' data-wpcpm-confirm="' . esc_attr( $args['confirm'] ) . '"' : ''
		);
		$out .= WPCPM_UI::nonce( $args['nonce'] );

		foreach ( array( 'action' => $args['action'] ) + $args['fields'] as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( (string) $value ) );
		}

		ob_start();
		WPCPM_Return::view_field( WPCPM_Sponsors_View::VIEW, $args['key'] );
		WPCPM_Return::part_field( $args['part'], (int) $args['report'] );

		return $out . (string) ob_get_clean() . $inner . '</form>';
	}

	/**
	 * The link to its status, for what only an Approved sponsor can have.
	 *
	 * @param string $key The company's key.
	 * @return string Escaped markup.
	 */
	private static function status_link( string $key ): string {
		return self::part_link( $key, __( 'Change the status', 'wpcredits-program-manager' ), 'record-status' );
	}

	/**
	 * A quiet button that leads to a part of the company, on whichever of its pages that is.
	 *
	 * @param string $key   The company's key.
	 * @param string $label Its words.
	 * @param string $id    The part's id without `wpcpm-`, as `url()` takes it.
	 * @return string Escaped markup.
	 */
	private static function part_link( string $key, string $label, string $id ): string {
		return WPCPM_UI::button(
			array(
				'label' => $label,
				'kind'  => 'secondary',
				'href'  => self::url( $key, $id ),
				'side'  => 'front',
			)
		);
	}

	/**
	 * What the last press did, in words, and the part it was made on. Taken once a drawing.
	 *
	 * @return array{tone: string, text: string, part: string}|null
	 */
	private static function outcome(): ?array {
		$said = WPCPM_Sponsors::page_outcome();

		return null === $said ? null : $said + array( 'part' => (string) preg_replace( '/^wpcpm-/', '', (string) WPCPM_Dashboard_Card::targeted() ) );
	}

	/**
	 * The message for one part, once: '' when the last press was made elsewhere.
	 *
	 * @param string $part The part, without `wpcpm-`.
	 * @return string Escaped markup.
	 */
	private static function message( string $part ): string {
		if ( null === self::$said || $part !== self::$said['part'] ) {
			return '';
		}

		$out        = WPCPM_Dashboard_Card::message( self::$said['tone'], self::$said['text'], 'wpcpm-sponsor-part__message' );
		self::$said = null;

		return $out;
	}

	/**
	 * Say at once, under the head, what a press did when the page drawn has none of the part it was made on: a company or a
	 * report that is gone. Nothing done is ever left unsaid.
	 *
	 * @param string ...$parts The parts this page draws.
	 */
	private static function leftover( string ...$parts ): void {
		if ( null !== self::$said && ! in_array( self::$said['part'], $parts, true ) ) {
			echo self::message( self::$said['part'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * A report by its ID, while it is on the site and names a company.
	 *
	 * @param int $id The report.
	 * @return WP_Post|null
	 */
	private static function report( int $id ): ?WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;

		return $post instanceof WP_Post && WPCPM_Sponsor_Report::POST_TYPE === $post->post_type && 'private' === $post->post_status && '' !== WPCPM_Sponsor_Report::sponsor_of( $post ) ? $post : null;
	}

	/**
	 * The sentence about a report that is gone.
	 *
	 * @return string
	 */
	private static function report_gone(): string {
		return __( 'That report is not on this site anymore.', 'wpcredits-program-manager' );
	}

	/**
	 * A company's name, or its key when it has none.
	 *
	 * @param string $key The company's key.
	 * @param array  $row Its record.
	 * @return string
	 */
	private static function name( string $key, array $row ): string {
		$name = trim( (string) $row['name'] );

		return '' !== $name ? $name : $key;
	}

	/**
	 * The IDs of some accounts.
	 *
	 * @param WP_User[] $members The accounts.
	 * @return int[]
	 */
	private static function ids( array $members ): array {
		return array_map(
			static function ( WP_User $one ) {
				return (int) $one->ID;
			},
			array_values( $members )
		);
	}
}
