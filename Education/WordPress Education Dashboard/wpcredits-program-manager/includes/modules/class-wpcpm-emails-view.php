<?php
/**
 * Administrator Dashboard - the Emails view: its pages, their addresses, and the list of the emails.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators read what the site's emails say and change it, at `?wpcpm_view=emails`; at the Emails tool's own
 * screen in wp-admin while the dashboard has no page (`WPCPM_Emails::render_admin_page()`).
 *
 * Three pages, one link each under the title: **Email texts**, the emails by who gets them; **Email log**, what was sent
 * (`WPCPM_Email_Log_View`); **Signature and footer**, the block every email ends with. An email has a page of its own, to
 * read and then to edit, which draws the signature and footer too (`WPCPM_Email_Page_View`).
 *
 * This class decides which page an address asks for and builds every address of them. What an email says and what a save
 * may hold are `WPCPM_Mail_Templates`', and the presses are the tool's (`WPCPM_Emails`): these classes draw. The list
 * searches the subjects and prints none, and never searches a body, since an edited text can hold a private link.
 *
 * Every argument starts with `wpcpm_`: on the site's front WordPress reads some short names, such as `s`, itself.
 */
final class WPCPM_Emails_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'emails';

	/** Which of the three pages is shown: none of its own for Email texts, or one of the two below. */
	const ARG_SHOW = 'wpcpm_emails';

	/** The Email log. */
	const PAGE_LOG = 'log';

	/** The Signature and footer. */
	const PAGE_FOOTER = 'footer';

	/** The one email shown, by its id. */
	const ARG_ONE = 'wpcpm_emails_one';

	/** What is done with the text shown, an email's or the footer's: read, or DO_EDIT. */
	const ARG_DO = 'wpcpm_emails_do';

	/** The text's boxes, to write in. */
	const DO_EDIT = 'edit';

	/** Words to find in the list of the emails. */
	const ARG_FIND = 'wpcpm_emails_find';

	/** The state the list is narrowed to: '' for every email, or one of the four below. */
	const ARG_STATE = 'wpcpm_emails_state';

	/** The emails nobody edited. */
	const STATE_UNEDITED = 'unedited';

	/** The emails that hold an edit, each of the two below included. */
	const STATE_EDITED = 'edited';

	/** The edits whose original an update changed since. */
	const STATE_CHANGED = 'changed';

	/** The edits an update set aside. */
	const STATE_ASIDE = 'set-aside';

	/** These pages' stylesheet: a phone's rows, a text as it is sent, and the boxes beside the placeholders. */
	const STYLE = 'wpcpm-emails-view';

	/**
	 * Whether the view is the page's: only while the site has the Emails tool. A site that takes the tool out of
	 * `wpcpm_tools` keeps sending its emails as they were last saved, and nothing answers these pages' presses.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_Tools' ) && null !== WPCPM_Tools::get( 'emails' );
	}

	/**
	 * An address of the view's: one of its three pages, one email's page, or either text open to edit.
	 *
	 * @param string $page '' for Email texts, PAGE_LOG or PAGE_FOOTER.
	 * @param string $id   The email whose page it is, '' for none; the footer's id leads to its own page.
	 * @param bool   $edit Whether the text's boxes are open.
	 * @param array  $list What the list is narrowed to, argument => value, so the way back leads to it as it stood.
	 * @return string Not escaped; an address of the tool's screen in wp-admin while the dashboard has no page.
	 */
	public static function url( string $page = '', string $id = '', bool $edit = false, array $list = array() ): string {
		$home   = WPCPM_Admin_Redirects::emails_moved() ? (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ) : admin_url( 'admin.php?page=' . WPCPM_Admin_Redirects::PAGE_EMAILS );
		$footer = self::PAGE_FOOTER === $page || WPCPM_Mail_Templates::FOOTER === $id;

		return WPCPM_List_State::address(
			$home,
			array(
				self::ARG_SHOW => $footer ? self::PAGE_FOOTER : $page,
				self::ARG_ONE  => $footer ? '' : $id,
				self::ARG_DO   => $edit ? self::DO_EDIT : '',
			) + $list
		);
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			return;
		}

		self::render_page(
			array_merge(
				array(
					'page_name' => '',
					'messages'  => null,
				),
				$frame
			)
		);
	}

	/**
	 * The page the address asks for.
	 *
	 * @param array $frame `render()`'s, complete.
	 */
	private static function render_page( array $frame ): void {
		$page = self::page();

		WPCPM_UI::register_assets();
		wp_enqueue_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/emails-view.css', array( WPCPM_UI::STYLE ), WPCPM_VERSION );

		if ( self::PAGE_LOG === $page ) {
			WPCPM_Email_Log_View::render( $frame );

			return;
		}

		$edit = self::DO_EDIT === WPCPM_Request::key( self::ARG_DO );

		if ( self::PAGE_FOOTER === $page ) {
			WPCPM_Email_Page_View::render_footer( $frame, $edit );

			return;
		}

		$id = WPCPM_Request::key( self::ARG_ONE );

		// An address that names no email of the site's shows them all.
		if ( '' !== $id && null !== WPCPM_Mail_Templates::get( $id ) ) {
			WPCPM_Email_Page_View::render( $frame, $id, array_diff( self::narrowed(), array( '' ) ), $edit );

			return;
		}

		self::render_list( $frame );
	}

	/**
	 * Which of the three pages the address asks for.
	 *
	 * @return string PAGE_LOG, PAGE_FOOTER, or '' for Email texts and for a name that is no page.
	 */
	private static function page(): string {
		$page = WPCPM_Request::key( self::ARG_SHOW );

		return in_array( $page, array( self::PAGE_LOG, self::PAGE_FOOTER ), true ) ? $page : '';
	}

	/**
	 * The head, then what the page has to say, then what the last press of these pages did.
	 *
	 * @param array  $frame `render()`'s.
	 * @param string $title The title, escaped.
	 * @param string $lede  The line under it, escaped markup, or ''.
	 */
	public static function render_head( array $frame, string $title, string $lede ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . $frame['page_name'] . '<p class="wpcpm-head__title">' . $title . '</p>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard and by the callers.
			. ( '' === $lede ? '' : '<p class="wpcpm-head__lede">' . $lede . '</p>' ) . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the callers.

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		$said = WPCPM_Flash::take( WPCPM_Emails::FLASH );

		if ( is_array( $said ) && isset( $said['type'], $said['text'] ) ) {
			echo WPCPM_Dashboard_Card::message( (string) $said['type'], (string) $said['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * The three pages, a link each, and the name of the one shown as the heading its parts stand under.
	 *
	 * @param string $shown `page()`'s answer.
	 */
	public static function render_links( string $shown ): void {
		$names = array(
			''                => __( 'Email texts', 'wpcredits-program-manager' ),
			self::PAGE_LOG    => __( 'Email log', 'wpcredits-program-manager' ),
			self::PAGE_FOOTER => __( 'Signature and footer', 'wpcredits-program-manager' ),
		);
		$items = array();

		foreach ( $names as $page => $label ) {
			$items[] = array(
				'label'   => $label,
				'href'    => self::url( $page ),
				'current' => $page === $shown,
			);
		}

		$pages = WPCPM_UI::pages(
			array(
				'label' => __( 'Emails', 'wpcredits-program-manager' ),
				'items' => $items,
			)
		);

		echo $pages; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
		printf( '<h2 class="screen-reader-text">%s</h2>', esc_html( $names[ $shown ] ) );
	}

	/*
	 * Email texts
	 * --------------------------------------------------------------------
	 */

	/**
	 * The groups of the list, by who gets the email: an email's audience => the group's name. '' is an email that goes to
	 * several kinds of people, and takes any audience a later release adds, so no email is ever left out.
	 *
	 * @return string[]
	 */
	private static function groups(): array {
		return array(
			'student'       => __( 'To students', 'wpcredits-program-manager' ),
			'mentor'        => __( 'To mentors', 'wpcredits-program-manager' ),
			'institution'   => __( 'To institution members', 'wpcredits-program-manager' ),
			'sponsor'       => __( 'To sponsor members', 'wpcredits-program-manager' ),
			'administrator' => __( 'To Administrators', 'wpcredits-program-manager' ),
			'applicant'     => __( 'To applicants with no account', 'wpcredits-program-manager' ),
			''              => __( 'To several kinds of people', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The states the list can be narrowed to, in the words its rows say them in.
	 *
	 * @return string[]
	 */
	private static function states(): array {
		return array(
			self::STATE_UNEDITED => __( 'Not edited', 'wpcredits-program-manager' ),
			self::STATE_EDITED   => __( 'Edited', 'wpcredits-program-manager' ),
			self::STATE_CHANGED  => __( 'Original changed', 'wpcredits-program-manager' ),
			self::STATE_ASIDE    => __( 'Edit set aside', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What the list is narrowed to, as the address asks for it.
	 *
	 * @return string[] ARG_FIND => the words typed, ARG_STATE => one of `states()`; '' for either when not asked.
	 */
	public static function narrowed(): array {
		$state = WPCPM_Request::key( self::ARG_STATE );
		$find  = '';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( isset( $_GET[ self::ARG_FIND ] ) && is_scalar( $_GET[ self::ARG_FIND ] ) ) {
			$find = trim( sanitize_text_field( wp_unslash( (string) $_GET[ self::ARG_FIND ] ) ) );
		}
		// phpcs:enable

		return array(
			self::ARG_FIND  => $find,
			self::ARG_STATE => isset( self::states()[ $state ] ) ? $state : '',
		);
	}

	/**
	 * Every email the site can edit, with its group and where its edit stands.
	 *
	 * @return array[] An email's id => id, label, trigger, group (a key of `groups()`) and state
	 *                 (`WPCPM_Mail_Templates::state()`'s answer).
	 */
	private static function emails(): array {
		$groups = self::groups();
		$emails = array();

		foreach ( WPCPM_Mail_Templates::all() as $id => $entry ) {
			$emails[ $id ] = array(
				'id'      => (string) $id,
				'label'   => (string) $entry['label'],
				'trigger' => (string) $entry['trigger'],
				'group'   => isset( $groups[ $entry['audience'] ] ) ? (string) $entry['audience'] : '',
				'state'   => WPCPM_Mail_Templates::state( $id ),
			);
		}

		return $emails;
	}

	/**
	 * Whether an email holds an edit an Administrator has to look at: one an update set aside, or one whose original it
	 * changed since.
	 *
	 * @param array $state What `WPCPM_Mail_Templates::state()` answered.
	 * @return bool
	 */
	public static function needs_look( array $state ): bool {
		return in_array( $state['state'], array( WPCPM_Mail_Templates::STATE_CHANGED, WPCPM_Mail_Templates::STATE_SET_ASIDE ), true );
	}

	/**
	 * Whether the list keeps an email, for what it is narrowed to.
	 *
	 * The search reads the email's name, its subject as it is sent now, who gets it and what sends it. It reads no body: an
	 * edited one can hold a private link, and a list that is found by a text's words says what the text holds.
	 *
	 * @param array    $email    One of `emails()`.
	 * @param string[] $narrowed `narrowed()`.
	 * @return bool
	 */
	private static function keeps( array $email, array $narrowed ): bool {
		$state = $email['state']['state'];
		$fits  = array(
			self::STATE_UNEDITED => WPCPM_Mail_Templates::STATE_SHIPPED === $state,
			self::STATE_EDITED   => WPCPM_Mail_Templates::STATE_SHIPPED !== $state,
			self::STATE_CHANGED  => WPCPM_Mail_Templates::STATE_CHANGED === $state,
			self::STATE_ASIDE    => WPCPM_Mail_Templates::STATE_SET_ASIDE === $state,
		);

		if ( ! ( $fits[ $narrowed[ self::ARG_STATE ] ] ?? true ) ) {
			return false;
		}

		$find = self::fold( $narrowed[ self::ARG_FIND ] );

		if ( '' === $find ) {
			return true;
		}

		$reads = array(
			$email['label'],
			(string) WPCPM_Mail_Templates::text_of( $email['id'] )['subject'],
			self::groups()[ $email['group'] ],
			self::audience_label( $email['group'] ),
			$email['trigger'],
		);

		return false !== strpos( self::fold( implode( "\n", $reads ) ), $find );
	}

	/**
	 * A text as it is compared: no accents, no capitals.
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( trim( $text ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Email texts: every email the site can edit, by who gets it.
	 *
	 * An email that needs a look is over the groups and in its own group too, so the groups' numbers add up to all of them.
	 * While the list is narrowed the groups alone are drawn, open, so no email is there twice.
	 *
	 * @param array $frame `render()`'s.
	 */
	private static function render_list( array $frame ): void {
		$lede = esc_html__( 'The emails this site sends, and what each one says. One nobody edited is sent in its original words.', 'wpcredits-program-manager' ) . ' ' . sprintf(
			/* translators: %s: a link, "Settings > Who is emailed". */
			esc_html__( 'Who gets the emails about new applications, signed agreements and reports is set in %s.', 'wpcredits-program-manager' ),
			WPCPM_Settings_View::link( 'who-is-emailed', __( 'Settings > Who is emailed', 'wpcredits-program-manager' ) )
		);

		self::render_head( $frame, esc_html__( 'Emails', 'wpcredits-program-manager' ), trim( $lede . ' ' . WPCPM_Guide_Jobs::link( 'email-texts', __( 'Email texts', 'wpcredits-program-manager' ) ) ) );
		self::render_links( '' );

		$narrowed = self::narrowed();
		$asked    = array_diff( $narrowed, array( '' ) );
		$all      = self::emails();
		$kept     = array();

		foreach ( $all as $id => $email ) {
			if ( self::keeps( $email, $narrowed ) ) {
				$kept[ $id ] = $email;
			}
		}

		self::render_narrow( $narrowed, $all, $kept );

		if ( array() === $kept ) {
			echo WPCPM_UI::none_found( __( 'No email matches.', 'wpcredits-program-manager' ), self::fields( $narrowed ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		echo '<div class="wpcpm-emails__groups">';

		$look = array() !== $asked ? array() : array_filter(
			$kept,
			static function ( $email ) {
				return self::needs_look( $email['state'] );
			}
		);

		if ( array() !== $look ) {
			self::render_group( 'needs-a-look', __( 'Needs a look', 'wpcredits-program-manager' ), $look, true, $asked );
		}

		foreach ( self::groups() as $audience => $title ) {
			$emails = array_filter(
				$kept,
				static function ( $email ) use ( $audience ) {
					return $audience === $email['group'];
				}
			);

			if ( array() !== $emails ) {
				self::render_group( '' === $audience ? 'several' : $audience, $title, $emails, array() !== $asked, $asked );
			}
		}

		echo '</div>';
	}

	/**
	 * The fields that narrow the list: the search and a state.
	 *
	 * @param string[] $narrowed `narrowed()`.
	 * @return array[] As `WPCPM_UI::narrow()` takes them.
	 */
	private static function fields( array $narrowed ): array {
		return array(
			array(
				'key'   => self::ARG_FIND,
				'id'    => 'wpcpm-emails-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find an email', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'hint'  => __( 'Searches the name, the subject and when it is sent.', 'wpcredits-program-manager' ),
				'value' => $narrowed[ self::ARG_FIND ],
			),
			array(
				'key'     => self::ARG_STATE,
				'id'      => 'wpcpm-emails-state',
				'name'    => self::ARG_STATE,
				'label'   => __( 'State', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array( '' => __( 'All', 'wpcredits-program-manager' ) ) + self::states(),
				'value'   => $narrowed[ self::ARG_STATE ],
			),
		);
	}

	/**
	 * The fields that narrow the list, how many emails it holds, and what is chosen.
	 *
	 * @param string[] $narrowed `narrowed()`.
	 * @param array[]  $all      `emails()`.
	 * @param array[]  $kept     Those the list keeps.
	 */
	private static function render_narrow( array $narrowed, array $all, array $kept ): void {
		$fields = self::fields( $narrowed );

		if ( array() === array_diff( $narrowed, array( '' ) ) ) {
			$edited = count(
				array_filter(
					$all,
					static function ( $email ) {
						return WPCPM_Mail_Templates::STATE_SHIPPED !== $email['state']['state'];
					}
				)
			);
			/* translators: 1: how many emails the site can edit, 2: how many of them hold an edit. */
			$count = sprintf( _n( '%1$s email, %2$s edited.', '%1$s emails, %2$s edited.', count( $all ), 'wpcredits-program-manager' ), number_format_i18n( count( $all ) ), number_format_i18n( $edited ) );
		} else {
			/* translators: %s: how many emails match a search. */
			$count = sprintf( _n( '%s email matches.', '%s emails match.', count( $kept ), 'wpcredits-program-manager' ), number_format_i18n( count( $kept ) ) );
		}

		$chosen = WPCPM_UI::chosen(
			$fields,
			static function ( $key ) use ( $narrowed ) {
				return self::url( '', '', false, array_diff_key( $narrowed, array( $key => '' ) ) );
			},
			self::url()
		);

		echo '<form method="get" role="search">' . WPCPM_UI::hidden_fields( self::url(), array() ) . WPCPM_UI::narrow( $fields ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::list_head( $count ) . $chosen; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * One group: a fold with its number, and a table with a row an email.
	 *
	 * What sends an email is under its name, and says who gets it: the one thing a row of the last group needs beside it.
	 *
	 * @param string   $key    The group's name in its anchor.
	 * @param string   $title  Its title.
	 * @param array[]  $emails Its emails, of `emails()`.
	 * @param bool     $open   Whether it is open.
	 * @param string[] $asked  What the list is narrowed to, which the way to an email carries.
	 */
	private static function render_group( string $key, string $title, array $emails, bool $open, array $asked ): void {
		$columns = array(
			array(
				'key'    => 'email',
				'label'  => __( 'Email', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			array(
				'key'   => 'state',
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'joins' => true,
				'width' => '20%',
			),
			array(
				'key'   => 'edited',
				'label' => __( 'Last edited', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'width' => '24%',
			),
		);
		$id      = 'wpcpm-emails-' . $key;
		$out     = WPCPM_UI::card_open(
			array(
				'id'     => $id,
				'title'  => $title,
				'folds'  => true,
				/* translators: %s: how many emails a group holds. */
				'phrase' => sprintf( _n( '%s email', '%s emails', count( $emails ), 'wpcredits-program-manager' ), number_format_i18n( count( $emails ) ) ),
				'open'   => $open,
			)
		) . WPCPM_UI::table_open(
			$columns,
			array(
				'labelledby' => $id . '-title',
				'fixed'      => true,
			)
		);

		foreach ( $emails as $email ) {
			$plain = WPCPM_Mail_Templates::STATE_SHIPPED === $email['state']['state'];
			$out  .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], '<a href="' . esc_url( self::url( '', $email['id'], false, $asked ) ) . '">' . esc_html( $email['label'] ) . '</a>' . WPCPM_UI::cell_sub( $email['trigger'] ) )
				. WPCPM_UI::cell( $columns[1], self::state_words( $email['state'] ) )
				. WPCPM_UI::cell( $columns[2], esc_html( self::edited_by( $email['state'] ) ), $plain ? 'empty' : '' )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close() . WPCPM_UI::card_close( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and above.
	}

	/*
	 * What the list and an email's page both say
	 * --------------------------------------------------------------------
	 */

	/**
	 * The people an email goes to, in words.
	 *
	 * @param string $audience The entry's audience.
	 * @return string The recipient type's label, or "The people it concerns" for an email that goes to more than one kind.
	 */
	public static function audience_label( string $audience ): string {
		$types = WPCPM_Mail_Catalog::types();

		return $types[ $audience ] ?? __( 'The people it concerns', 'wpcredits-program-manager' );
	}

	/**
	 * An email's state in words: one nobody edited and an edit that stands are plain, one whose original an update has
	 * changed since is amber, and one set aside is red.
	 *
	 * @param array $state What `WPCPM_Mail_Templates::state()` answered.
	 * @return string Escaped markup.
	 */
	public static function state_words( array $state ): string {
		$words = self::states();

		// A tag is a few words on one line: the whole sentence, and why an edit was set aside, are on the email's page.
		if ( WPCPM_Mail_Templates::STATE_SET_ASIDE === $state['state'] ) {
			return WPCPM_UI::tag( $words[ self::STATE_ASIDE ], 'red' );
		}

		if ( WPCPM_Mail_Templates::STATE_CHANGED === $state['state'] ) {
			return WPCPM_UI::tag( $words[ self::STATE_CHANGED ], 'amber' );
		}

		return esc_html( $words[ WPCPM_Mail_Templates::STATE_SHIPPED === $state['state'] ? self::STATE_UNEDITED : self::STATE_EDITED ] );
	}

	/**
	 * When an email's edit was saved, in the site's time zone, and by whom, or that nobody ever edited it.
	 *
	 * @param array $state What `WPCPM_Mail_Templates::state()` answered.
	 * @return string Not escaped.
	 */
	public static function edited_by( array $state ): string {
		if ( WPCPM_Mail_Templates::STATE_SHIPPED === $state['state'] ) {
			return __( 'Never', 'wpcredits-program-manager' );
		}

		$user = $state['by'] ? get_user_by( 'id', (int) $state['by'] ) : false;
		$name = $user instanceof WP_User ? (string) $user->display_name : __( 'an account since removed', 'wpcredits-program-manager' );

		return sprintf(
			/* translators: 1: when an edit was saved, 2: who saved it. */
			__( '%1$s, by %2$s', 'wpcredits-program-manager' ),
			wp_date( 'j M Y, H:i', (int) $state['at'] ),
			$name
		);
	}
}
