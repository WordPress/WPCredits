<?php
/**
 * Institutions module - the People card and the three membership handlers.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who can act for an institution on this site, and the three ways that list changes.
 *
 * The card at the foot of an institution's dashboard names every account that can see this
 * school's students, how each one came by that access and since when, and carries a Remove
 * on every row, Leave on the viewer's own. Equal power is the design, not an oversight:
 * one member may remove any other, including the account the sync provisioned first. The
 * mitigation is that it cannot be done quietly. The confirm names the person, the school
 * and everyone who will be told; `detach()` writes an audit row and, when the last member
 * goes, tells the program managers; and a manager puts somebody back in one click from
 * `former_members_of()`.
 *
 * **The subject of a removal is placed by the subject's own stamp and never by the form.**
 * A member of B who posts a member of A's user ID is decided against A, is not a member of
 * A, and gets the one refusal. Reading the institution out of the request instead would
 * make the fence a suggestion, which is the shape of every fence bug this module has had.
 *
 * The institution's contact, the address the program records hold for the school, is marked
 * on the row whose account carries it and **nothing at all is attached to that mark**: it is
 * information about who the program writes to, not a rank. The mark used to take the row's
 * control away, on both surfaces, which meant a contact who left the school could not be
 * removed by their colleagues, by a program manager, or by themselves, and an institution
 * whose contact had gone could not be repaired from anywhere. The row now carries the same
 * control as every other, and the fact a manager relies on that address is said in the
 * confirm, where a warning belongs, rather than enforced by a control nobody has.
 *
 * A program manager has the same list for any institution on the Institutions screen: the
 * Accounts tab's Manage members view, which `render_manager()` draws, where Remove sits beside
 * the two handlers only a manager reaches, Add account and Re-add. Every form there posts
 * `RETURN_ADMIN`, and every handler, the invitations' too, comes back to that institution's
 * view (`manager_url()`), so a press lands on the list it changed.
 */
class WPCPM_Institution_People {

	/** Remove a member, or leave. Nonce keyed to the subject account. */
	const ACTION_REMOVE_MEMBER = 'wpcpm_remove_member';

	/** The manager backstop: create or adopt an account for an institution. */
	const ACTION_ADD_ACCOUNT = 'wpcpm_add_institution_account';

	/** The manager backstop: put a former member back. */
	const ACTION_READD = 'wpcpm_readd_institution_member';

	/**
	 * Flash channel, read by both renderers.
	 *
	 * The value carries the institution it is about, so a screen drawing the backstop under
	 * every pipeline row prints it under one of them and not under all of them.
	 */
	const FLASH = 'institution_people';

	/**
	 * What a refused Add account keeps of its form, one entry per institution, as
	 * `WPCPM_Flash::keep()` names a form: `people-add:<institution record>` (1.123.58).
	 */
	const KEPT_ADD = 'people-add:';

	/** Where a handler returns to, as a posted flag and never as a posted URL. */
	const RETURN_ADMIN = 'admin';

	/** The card's anchor, so a removal lands back on the list it changed. */
	const ANCHOR = 'wpcpm-people';

	/** The fold on the card that holds Add an account, where a refused press comes back to. */
	const ADD_ID = 'wpcpm-people-add';

	/** Whom the page's address asks Add an account for: `CONTACT`, the one person it can name without an address in it. */
	const ARG_ADD = 'wpcpm_people_add';

	/** The school's contact, as `ARG_ADD` asks for them. */
	const CONTACT = 'contact';

	/** The heading over the card's former members. */
	const FORMER_ID = 'wpcpm-people-former';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_REMOVE_MEMBER, array( __CLASS__, 'handle_remove_member' ) );
		add_action( 'admin_post_' . self::ACTION_ADD_ACCOUNT, array( __CLASS__, 'handle_add_account' ) );
		add_action( 'admin_post_' . self::ACTION_READD, array( __CLASS__, 'handle_readd' ) );
		WPCPM_Institution_Tutors::init();
	}

	/*
	 * The card
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the card is drawn at all for this reader: the first of `render()`'s two decisions, for the dashboard's row
	 * of links, which names no page the reader would find empty.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return bool
	 */
	public static function draws( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return false;
		}

		$view = WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_VIEW_ROSTER, WPCPM_Institution_Policy::subject_institution( $record_id ) );

		return ! empty( $view['allowed'] );
	}

	/**
	 * How many the card's head counts, for the link to its page.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return int
	 */
	public static function count_for( $record_id ) {
		return self::head_count( WPCPM_Institution_Members::members_of( trim( (string) $record_id ) ) );
	}

	/**
	 * The People card, the second page of an institution's Your institution view.
	 *
	 * Two decisions, both asked of the policy and neither re-implemented here: reading the
	 * card is `ACT_VIEW_ROSTER`, which the agreement gate closes for a member whose agreement
	 * is not settled, and the controls are `ACT_MANAGE_MEMBERS`. A refused viewer is drawn
	 * nothing at all rather than an empty card, because an empty card is itself an answer.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @param array  $context   The dashboard's context. Only `can_manage` is read here; the
	 *                          comment below says why the roster's read time is not this card's.
	 */
	public static function render( $record_id, array $context ) {
		$record_id = trim( (string) $record_id );

		if ( ! self::draws( $record_id ) ) {
			return;
		}

		$subject    = WPCPM_Institution_Policy::subject_institution( $record_id );
		$manage     = WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_MANAGE_MEMBERS, $subject );
		$can_change = ! empty( $manage['allowed'] );
		$can_manage = ! empty( $context['can_manage'] );
		// The context's `read` is the roster index's, which is the read time of the student
		// rows the other cards draw. This card draws no roster row: its one stale fact is the
		// institution's own name and contact address, so it prints when the pipeline index was
		// read and lets the roster's footer speak for the roster.
		$read    = self::index_read();
		$members = WPCPM_Institution_Members::members_of( $record_id );
		$name    = self::institution_name( $record_id );
		$contact = self::contact_email( $record_id );
		$viewer  = get_current_user_id();

		// The person Airtable names, when no account here holds their address. Forty of the
		// forty-two confirmed institutions have a contact and no account at all, so without
		// this row the card said "Institution representatives 0" directly under a header
		// naming that very person - a card that contradicts the page it sits on.
		$contact_name  = self::contact_person( $record_id );
		$contact_shown = ( '' !== $contact || '' !== $contact_name )
			&& ! self::holds_address( $members, $contact );

		// What the card draws besides its rows, decided once for both drawings (Stage B, Task 20, fix round 1).
		$shows = self::shows( $members, $contact_shown, $can_manage );

		// The Institution Dashboard on the shared parts (Stage B, Task 20): the same reader, the same data, read above.
		self::render_parts( $record_id, $context, $members, $name, $contact, $viewer, $can_change, $can_manage, $contact_name, $contact_shown, $read, $shows, '' );
	}

	/*
	 * The rules both drawings ask (Stage B, Task 20: one helper per rule, the old branch and the parts' both calling it)
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the card is drawn on the shared parts: on the Institution Dashboard's surface, which is live. Every other
	 * surface (Manage members on the Institutions screen draws `render_member()` under its own) draws today's card. The
	 * invitations ask the same through their own `parts()`; the tutor list is drawn inside this card's parts and asks
	 * nothing.
	 *
	 * @return bool
	 */
	public static function parts() {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'institution' === WPCPM_UI::surface();
	}

	/**
	 * How many people act for the institution, for the card's head: the live members, the people with an account here.
	 * The contact the program records name, drawn in a row of their own when no member holds that address, has no
	 * account and is not counted (1.123.98): a school whose only row is that contact reads 0, beside the line that says
	 * nobody can act for it.
	 *
	 * @param WP_User[] $members Every live member.
	 * @return int
	 */
	private static function head_count( array $members ) {
		return count( $members );
	}

	/**
	 * The card's first sentence: who sees the school's students, and, for a reader who may change the list, who may
	 * remove whom. A tutor reads the list and changes nothing, so the sentence about removing is left out for them.
	 *
	 * @param string $name       Institution name, as printed.
	 * @param bool   $can_change Whether the reader may remove anybody.
	 * @param bool   $can_manage Whether the reader is an Administrator.
	 * @return string
	 */
	private static function intro_sentence( $name, $can_change, $can_manage ) {
		return $can_change || $can_manage
			? sprintf(
				/* translators: %s: institution name. */
				__( 'Everyone here with an account can see %s\'s students on this site. Representatives can remove anyone, including themselves, and tutors change nothing. Remove takes away the person\'s access here and keeps their account. Nobody at the institution is emailed.', 'wpcredits-program-manager' ),
				$name
			)
			: sprintf(
				/* translators: %s: institution name. */
				__( 'Everyone here with an account can see %s\'s students on this site.', 'wpcredits-program-manager' ),
				$name
			);
	}

	/**
	 * The name a member's row and confirm give them: the display name, or the login when there is none.
	 *
	 * @param WP_User $member The account.
	 * @return string
	 */
	private static function member_name( WP_User $member ) {
		return '' !== trim( (string) $member->display_name ) ? (string) $member->display_name : (string) $member->user_login;
	}

	/**
	 * Whether a member's row holds the institution's contact address.
	 *
	 * @param WP_User $member  The account.
	 * @param string  $contact The program's contact address, lowercased, or ''.
	 * @return bool
	 */
	private static function is_contact( WP_User $member, $contact ) {
		return '' !== $contact && strtolower( trim( (string) $member->user_email ) ) === $contact;
	}

	/**
	 * What the contact's mark says, and its tooltip: on a member's row about the address, on the contact's own row
	 * about the person.
	 *
	 * @param bool $account Whether the row is a member's (an account) and not the contact's own.
	 * @return array{words: string, title: string}
	 */
	private static function mark_words( $account ) {
		return array(
			'words' => __( 'the institution\'s contact', 'wpcredits-program-manager' ),
			'title' => $account
				? __( 'The program writes to this address about the institution.', 'wpcredits-program-manager' )
				: __( 'The program writes to this person about the institution.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The hidden fields Remove and Leave post after their nonce: the action, the account, and the Institutions screen's
	 * flag when the press is made there.
	 *
	 * @param WP_User $member The account the control acts on.
	 * @param string  $origin `RETURN_ADMIN` from the manager screen, '' from the dashboard.
	 * @return array<string, string> Name to value, in the order posted.
	 */
	private static function remove_fields( WP_User $member, $origin ) {
		$fields = array(
			'action' => self::ACTION_REMOVE_MEMBER,
			'member' => (string) (int) $member->ID,
		);

		if ( self::RETURN_ADMIN === $origin ) {
			$fields['wpcpm_from'] = self::RETURN_ADMIN;
		}

		return $fields;
	}

	/**
	 * Hidden fields as today's forms print them, one input to a name. Public: the invitations and the tutor list print
	 * theirs through it.
	 *
	 * @param array<string, string> $fields Name to value.
	 * @return string Escaped markup.
	 */
	public static function hidden_html( array $fields ) {
		$out = '';

		foreach ( $fields as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( (string) $name ), esc_attr( (string) $value ) );
		}

		return $out;
	}

	/**
	 * How a member came by their access and since when, in its pieces: the sentence's format, the way, and the day ('' when
	 * no date was recorded, and the format then has no place for one).
	 *
	 * @param WP_User $member The account.
	 * @return array{format: string, how: string, day: string}
	 */
	private static function facts_parts( WP_User $member ) {
		$facts = get_user_meta( $member->ID, WPCPM_Institution_Members::META_MEMBERSHIP, true );
		$how   = is_array( $facts ) && isset( $facts['how'] ) ? (string) $facts['how'] : '';
		$since = is_array( $facts ) && isset( $facts['since'] ) ? (int) $facts['since'] : 0;

		if ( ! $since ) {
			return array(
				/* translators: %s: how the membership came about. */
				'format' => __( '%s; the date was not recorded.', 'wpcredits-program-manager' ),
				'how'    => self::how_label( $how ),
				'day'    => '',
			);
		}

		return array(
			/* translators: 1: how the membership came about, 2: date. */
			'format' => __( '%1$s, %2$s.', 'wpcredits-program-manager' ),
			'how'    => self::how_label( $how ),
			'day'    => WPCPM_Dates::day( $since ),
		);
	}

	/**
	 * The card's outcome, taken from the flash once and kept for the request: its status, its tone, its sentence and
	 * what it adds. Null when there is none for this institution, and for a flash about another one (routing, not
	 * authorization: which card prints a sentence, never who may read one). Both drawings print what this answers.
	 *
	 * @param string $record_id The institution whose card is being drawn.
	 * @return array{status: string, tone: string, text: string, detail: string}|null
	 */
	private static function message_for( $record_id ) {
		$flash  = WPCPM_Flash::take( self::FLASH );
		$status = is_array( $flash ) && isset( $flash['status'] ) ? sanitize_key( (string) $flash['status'] ) : sanitize_key( (string) $flash );
		$detail = is_array( $flash ) && isset( $flash['detail'] ) ? (string) $flash['detail'] : '';
		$about  = is_array( $flash ) && isset( $flash['record'] ) ? trim( (string) $flash['record'] ) : '';

		// Routing, not authorization: which card prints a sentence, never who may read one.
		// Every fence in this module is the policy's, and this comparison decides nothing
		// about access.
		if ( trim( (string) $record_id ) !== $about ) {
			return null;
		}

		$messages = self::messages();

		if ( ! isset( $messages[ $status ] ) ) {
			return null;
		}

		return array(
			'status' => $status,
			'tone'   => $messages[ $status ][0],
			'text'   => $messages[ $status ][1],
			'detail' => $detail,
		);
	}

	/*
	 * The card on the shared parts (Stage B, Task 20)
	 * --------------------------------------------------------------------
	 */

	/**
	 * The card on the parts (design 6.4): the shell's card fold, open, on today's anchor, its head the card's name and how
	 * many people it names in words; today's intro sentence (the view's lede says what the view holds, this sentence who
	 * sees the students and who may remove whom, which the lede does not); the people as rows with their facts under the
	 * name; the invitations and the invite form; for an Administrator Add an account and the former members; the tutor list;
	 * the read line. Every outcome through the shell's message.
	 *
	 * @param string    $record_id     Airtable institution record ID.
	 * @param array     $context       The dashboard's context, handed to the tutor list.
	 * @param WP_User[] $members       Every live member.
	 * @param string    $name          Institution name, as printed.
	 * @param string    $contact       The program's contact address, lowercased, or ''.
	 * @param int       $viewer        Who is looking.
	 * @param bool      $can_change    Whether the viewer may remove anybody.
	 * @param bool      $can_manage    Whether the viewer is an Administrator.
	 * @param string    $contact_name  The contact's name as the program records hold it, or ''.
	 * @param bool      $contact_shown Whether the contact's own row is drawn.
	 * @param int       $read          When the pipeline index was read, or 0.
	 * @param array     $shows         What `shows()` decided: the list, the empty line, the Administrator's part.
	 * @param string    $origin        `RETURN_ADMIN` from the manager screen, '' from the dashboard, for the rows' forms.
	 */
	private static function render_parts( $record_id, array $context, array $members, $name, $contact, $viewer, $can_change, $can_manage, $contact_name, $contact_shown, $read, array $shows, $origin ) {
		$count = self::head_count( $members );

		WPCPM_Dashboard_Card::open(
			array(
				'key'           => 'people',
				'title'         => __( 'Representatives and tutors', 'wpcredits-program-manager' ),
				/* translators: %s: how many people act for the institution. */
				'state'         => sprintf( _n( '%s person', '%s people', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
				'open'          => true,
				'prefix'        => 'wpcpm-',
				'id_on'         => 'section',
				'section_class' => '',
			)
		);

		echo WPCPM_UI::intro( self::intro_sentence( $name, $can_change, $can_manage ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.

		// A refused Add an account is said at its form, which comes back open with what was typed; every other outcome here.
		$kept = $shows['accounts'] ? self::kept_add( $record_id ) : array();
		$said = $kept ? self::message_for( $record_id ) : null;

		if ( ! $kept ) {
			self::render_message( $record_id );
		}

		if ( $shows['list'] ) {
			if ( $can_change && self::is_only_representative( $viewer, $members ) ) {
				echo WPCPM_UI::intro( __( 'You are the only representative here. Before you leave, invite a colleague as a representative and wait until they have joined. Leaving cancels the invitations you sent.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
			}

			$list = WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $members as $member ) {
				$list .= self::member_row_parts( $member, $members, $name, $contact, $viewer, $can_change, $origin );
			}

			if ( $contact_shown ) {
				$list .= self::contact_row_parts( $record_id, $contact_name, self::contact_email_raw( $record_id ), $can_change || $can_manage, $shows['accounts'] );
			}

			echo $list . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row() and the row builders.
		}

		if ( $shows['empty'] ) {
			echo WPCPM_UI::list_empty( __( 'Nobody can act for this institution on this site right now.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
		}

		WPCPM_Institution_Invite::render_message( $record_id );
		WPCPM_Institution_Invite::render_pending( $record_id );
		WPCPM_Institution_Invite::render_form( $record_id );

		// What only an Administrator can do for the school's accounts, beside the invitation it is the other way of.
		if ( $shows['accounts'] ) {
			$fill = $kept ? $kept : self::contact_to_add( $record_id, $members );

			echo self::add_form_parts( $record_id, $fill, $said ) . self::former_parts( $record_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in the two builders.
		}

		WPCPM_Institution_Tutors::render( $record_id, $context );

		self::render_read_line( $read );

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * What a refused Add an account kept for its form, or nothing when none was refused.
	 *
	 * @param string $record_id The institution whose card is drawn.
	 * @return array{name?: string, email?: string}
	 */
	private static function kept_add( $record_id ) {
		$kept = WPCPM_Flash::kept( self::KEPT_ADD . $record_id );

		if ( array() === $kept['values'] ) {
			return array();
		}

		$typed = array();

		foreach ( array( 'name', 'email' ) as $field ) {
			$typed[ $field ] = isset( $kept['values'][ $field ] ) && is_scalar( $kept['values'][ $field ] ) ? (string) $kept['values'][ $field ] : '';
		}

		return $typed;
	}
	/**
	 * The school's contact for Add an account, when the page's address asks for them (the Accounts view's link does) and
	 * no member holds their address. Read from the school's record, so the address of the page holds no person's.
	 *
	 * @param string    $record_id The institution.
	 * @param WP_User[] $members   Who acts for it.
	 * @return array<string, string> `name` and `email`; nothing when not asked, or when there is nobody to add.
	 */
	private static function contact_to_add( $record_id, array $members ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It opens a form, which changes nothing.
		$asked = isset( $_GET[ self::ARG_ADD ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG_ADD ] ) ) : '';
		$email = self::contact_email_raw( $record_id );

		if ( self::CONTACT !== $asked || '' === $email ) {
			return array();
		}

		foreach ( $members as $member ) {
			if ( self::contact_email( $record_id ) === strtolower( trim( (string) $member->user_email ) ) ) {
				return array();
			}
		}

		return array(
			'name'  => self::contact_person( $record_id ),
			'email' => $email,
		);
	}


	/**
	 * Add an account on the parts, a fold: who sees it and what the press does, then a name, an address and the button.
	 * It posts what the Institutions screen's form posts, without the flag that sends the press back there.
	 *
	 * @param string     $record_id The institution the account is for.
	 * @param array      $kept      What the form holds, which also opens it: what a refused press typed (`kept_add()`),
	 *                              the contact (`contact_to_add()`), or nothing.
	 * @param array|null $said      `message_for()`: why it was refused, or null.
	 * @return string Escaped markup.
	 */
	private static function add_form_parts( $record_id, array $kept, $said ) {
		return WPCPM_UI::inner_open(
			array(
				'title' => __( 'Add a representative now', 'wpcredits-program-manager' ),
				'open'  => array() !== $kept,
				'id'    => self::ADD_ID,
			)
		)
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. WPCPM_UI::nonce( self::ACTION_ADD_ACCOUNT . '_' . $record_id )
			. self::hidden_html(
				array(
					'action' => self::ACTION_ADD_ACCOUNT,
					'record' => (string) $record_id,
				)
			)
			. WPCPM_UI::intro( __( 'Only Administrators see this. The person can act for the institution right away, and a new account gets an email with a link to set a password. An address that already has an account can be added only when that account belongs to a mentor or to a former member of this institution.', 'wpcredits-program-manager' ) )
			. ( null !== $said ? self::message_html( $said ) : '' )
			. WPCPM_UI::field(
				array(
					'type'  => 'text',
					'id'    => 'wpcpm-people-name-' . $record_id,
					'name'  => 'name',
					'label' => __( 'Name', 'wpcredits-program-manager' ),
					'value' => $kept['name'] ?? '',
					'need'  => 'optional',
				)
			)
			. WPCPM_UI::field(
				array(
					'type'    => 'email',
					'id'      => 'wpcpm-people-email-' . $record_id,
					'name'    => 'email',
					'label'   => __( 'Email address', 'wpcredits-program-manager' ),
					'value'   => $kept['email'] ?? '',
					'need'    => 'required',
					'problem' => null !== $said && 'bad-email' === $said['status'] ? $said['text'] : '',
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Add account', 'wpcredits-program-manager' ),
							'side'  => 'front',
						)
					),
				)
			)
			. '</form>' . WPCPM_UI::inner_close();
	}

	/**
	 * The institution's former members on the parts, each with Re-add: nothing when there is none. One who acts for
	 * another institution now has a line that says so and no button, since an account acts for one at a time.
	 *
	 * @param string $record_id The institution whose card is drawn.
	 * @return string Escaped markup.
	 */
	private static function former_parts( $record_id ) {
		$former = WPCPM_Institution_Members::former_members_of( $record_id );

		if ( ! $former ) {
			return '';
		}

		$out = WPCPM_UI::heading( __( 'Former members', 'wpcredits-program-manager' ), 'h4', self::FORMER_ID ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( $former as $member ) {
			$elsewhere = '' !== WPCPM_Institution_Members::institution_of( $member );

			$out .= WPCPM_UI::row(
				array(
					'name'    => self::member_name( $member ),
					'facts'   => array( (string) $member->user_email ),
					'note'    => $elsewhere ? __( 'Acts for another institution now, so they cannot be added back here.', 'wpcredits-program-manager' ) : '',
					'actions' => $elsewhere ? array() : array( self::readd_form_parts( $member, $record_id ) ),
				)
			);
		}

		return $out . WPCPM_UI::list_close();
	}

	/**
	 * Re-add on the parts: one press gives a former member their access back, at the level they had.
	 *
	 * @param WP_User $member    The former member.
	 * @param string  $record_id The institution they are put back on.
	 * @return string Escaped markup.
	 */
	private static function readd_form_parts( WP_User $member, $record_id ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. WPCPM_UI::nonce( self::ACTION_READD . '_' . (int) $member->ID )
			. self::hidden_html(
				array(
					'action' => self::ACTION_READD,
					'member' => (string) (int) $member->ID,
					'record' => (string) $record_id,
				)
			)
			. WPCPM_UI::button(
				array(
					'label'   => __( 'Re-add', 'wpcredits-program-manager' ),
					'kind'    => 'secondary',
					'context' => self::member_name( $member ),
					'side'    => 'front',
				)
			)
			. '</form>';
	}

	/**
	 * One member's row on the parts (parts design 2.8, people rows): the name as it is, the contact's neutral
	 * tag with today's tooltip on the row that holds its address, the facts under the name (the address, Representative
	 * or Tutor, how and since when, the day whole), and Remove or Leave (quiet red) for a reader who may change the list.
	 *
	 * @param WP_User   $member     The account being drawn.
	 * @param WP_User[] $members    Every live member, for the count the confirm names.
	 * @param string    $name       Institution name, as printed.
	 * @param string    $contact    The program's contact address, lowercased, or ''.
	 * @param int       $viewer     Who is looking, so their own row offers Leave.
	 * @param bool      $can_change Whether the viewer may remove anybody at all.
	 * @param string    $origin     `RETURN_ADMIN` from the manager screen, '' from the dashboard.
	 * @return string Escaped markup.
	 */
	private static function member_row_parts( WP_User $member, array $members, $name, $contact, $viewer, $can_change, $origin ) {
		$is_contact = self::is_contact( $member, $contact );
		$is_self    = self::is_self( $viewer, $member );
		$facts      = self::facts_parts( $member );
		$mark       = self::mark_words( true );

		return WPCPM_UI::row(
			array(
				'name'    => self::member_name( $member ),
				'tag'     => $is_contact ? array(
					'words' => $mark['words'],
					'tone'  => '',
					'title' => $mark['title'],
				) : null,
				'facts'   => array(
					(string) $member->user_email,
					self::level_label( WPCPM_Institution_Members::level_of( $member ) ),
					array( 'html' => sprintf( esc_html( $facts['format'] ), esc_html( $facts['how'] ), '' !== $facts['day'] ? WPCPM_UI::whole( $facts['day'] ) : '' ) ),
				),
				'actions' => $can_change ? array( self::remove_form_parts( $member, $members, $name, $is_self, $is_contact, $origin ) ) : array(),
			)
		);
	}

	/**
	 * The contact the program records name, who holds no account here, as a row on the parts: the name (or "Name not
	 * recorded"), the contact's tag with today's tooltip, the address as its fact, today's sentence as its note, and no
	 * control, since there is nothing here to remove (`render_contact_row()` says why).
	 *
	 * @param string $record_id The institution whose card is drawn, for the note.
	 * @param string $name      The contact's name as the program records hold it, or ''.
	 * @param string $email     The contact's address as the program records hold it, or ''.
	 * @param bool   $full      Whether the reader may change the list or manages the program, for the note.
	 * @param bool   $adds      Whether the card holds Add an account: a contact with an address and no account here has
	 *                          the way to it, the form filled in, and the note says only what the records say.
	 * @return string Escaped markup.
	 */
	private static function contact_row_parts( $record_id, $name, $email, $full, $adds ) {
		$name  = trim( (string) $name );
		$email = trim( (string) $email );
		$mark  = self::mark_words( false );
		$adds  = $adds && '' !== $email && null === self::former_at( $record_id, $email );
		$way   = $adds ? WPCPM_UI::button(
			array(
				'label'   => __( 'Add an account', 'wpcredits-program-manager' ),
				'kind'    => 'quiet',
				'href'    => add_query_arg( array( self::ARG_ADD => self::CONTACT ), self::card_url( $record_id ) ) . '#' . self::ADD_ID,
				'context' => $name,
				'side'    => 'front',
			)
		) : '';

		return WPCPM_UI::row(
			array(
				'name'    => '' !== $name ? $name : __( 'Name not recorded', 'wpcredits-program-manager' ),
				'tag'     => array(
					'words' => $mark['words'],
					'tone'  => '',
					'title' => $mark['title'],
				),
				'facts'   => '' !== $email ? array( $email ) : array(),
				'note'    => $adds ? __( 'Named in the program records, with no account on this site yet.', 'wpcredits-program-manager' ) : self::contact_note( $record_id, $email, $full ),
				'actions' => array_filter( array( $way ) ),
			)
		);
	}

	/**
	 * The account a former member of this school keeps under an address.
	 *
	 * @param string $record_id The institution.
	 * @param string $email     The address as the program records hold it, or ''.
	 * @return WP_User|null Null when no former member holds it.
	 */
	private static function former_at( $record_id, $email ) {
		$address = strtolower( trim( (string) $email ) );

		foreach ( '' !== $address ? WPCPM_Institution_Members::former_members_of( $record_id ) : array() as $account ) {
			if ( self::holds_address( array( $account ), $address ) ) {
				return $account;
			}
		}

		return null;
	}

	/**
	 * Remove, or Leave on the reader's own row, on the parts: the quiet red button with today's question, posting what
	 * today's form posts (its nonce without an id, its referer), the person named for a screen reader.
	 *
	 * @param WP_User   $member     The account the control acts on.
	 * @param WP_User[] $members    Every live member, for the count the confirm names.
	 * @param string    $name       Institution name, as printed.
	 * @param bool      $is_self    Whether the viewer is removing themselves.
	 * @param bool      $is_contact Whether this row holds the institution's contact address.
	 * @param string    $origin     `RETURN_ADMIN` from the manager screen, '' from the dashboard.
	 * @return string Escaped markup.
	 */
	private static function remove_form_parts( WP_User $member, array $members, $name, $is_self, $is_contact, $origin ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. WPCPM_UI::nonce( self::ACTION_REMOVE_MEMBER . '_' . (int) $member->ID )
			. self::hidden_html( self::remove_fields( $member, $origin ) )
			. WPCPM_UI::button(
				array(
					'label'   => self::remove_label( $is_self ),
					'kind'    => 'quiet-danger',
					'confirm' => self::confirm_text( $member, $name, $is_self, $is_contact, max( 0, count( $members ) - 1 ) ),
					'context' => self::member_name( $member ),
					'side'    => 'front',
				)
			)
			. '</form>';
	}

	/**
	 * The words of a member's control: Leave on the reader's own row, Remove on every other.
	 *
	 * @param bool $is_self Whether the row is the reader's own.
	 * @return string
	 */
	private static function remove_label( $is_self ) {
		return $is_self ? __( 'Leave', 'wpcredits-program-manager' ) : __( 'Remove', 'wpcredits-program-manager' );
	}

	/**
	 * Whether a row is the reader's own, so it offers Leave and its confirm speaks to the reader.
	 *
	 * @param int     $viewer Who is looking.
	 * @param WP_User $member The row's account.
	 * @return bool
	 */
	private static function is_self( $viewer, WP_User $member ) {
		return (int) $viewer === (int) $member->ID;
	}

	/**
	 * Whether the reader is the school's one representative, so nobody could act for it once they leave: a tutor's account
	 * sees the students and changes nothing.
	 *
	 * @param int       $viewer  Who is looking.
	 * @param WP_User[] $members Every live member.
	 * @return bool
	 */
	private static function is_only_representative( $viewer, array $members ) {
		$representatives = array();

		foreach ( $members as $member ) {
			if ( WPCPM_Institution_Members::LEVEL_REPRESENTATIVE === WPCPM_Institution_Members::level_of( $member ) ) {
				$representatives[] = (int) $member->ID;
			}
		}

		return array( (int) $viewer ) === $representatives;
	}

	/**
	 * What the card draws besides its rows: the list (members, or the contact's own row), the line saying nobody can act
	 * for the school (whenever no account does, contact row or not), and for an Administrator Add an account and the former
	 * members.
	 *
	 * @param WP_User[] $members       Every live member.
	 * @param bool      $contact_shown Whether the contact's own row is drawn.
	 * @param bool      $can_manage    Whether the reader is an Administrator.
	 * @return array{list: bool, empty: bool, accounts: bool}
	 */
	private static function shows( array $members, $contact_shown, $can_manage ) {
		return array(
			'list'     => $members || $contact_shown,
			'empty'    => empty( $members ),
			'accounts' => (bool) $can_manage,
		);
	}

	/**
	 * One member's row.
	 *
	 * The institution's contact is marked and the mark takes nothing away: the row carries the
	 * same control as every other one, because a contact who has left the school has to be
	 * removable by their colleagues and by a program manager alike. What the mark does is
	 * put a sentence in that row's confirm saying the program will go on writing to the
	 * address, so the person pressing Remove knows the school is about to have no contact on
	 * record. The mark and its tooltip say who the program writes to, which is what a school
	 * needs to know about the address; where the program keeps it is not its business.
	 *
	 * @param WP_User   $member     The account being drawn.
	 * @param WP_User[] $members    Every live member, for the count the confirm names.
	 * @param string    $name       Institution name, as printed.
	 * @param string    $contact    The program's contact address, lowercased, or ''.
	 * @param int       $viewer     Who is looking, so their own row offers Leave.
	 * @param bool      $can_change Whether the viewer may remove anybody at all.
	 * @param string    $origin     `RETURN_ADMIN` from the manager screen, '' from the dashboard.
	 */
	private static function render_member( WP_User $member, array $members, $name, $contact, $viewer, $can_change, $origin ) {
		$is_contact = self::is_contact( $member, $contact );
		$is_self    = self::is_self( $viewer, $member );

		echo '<li class="wpcpm-people__member">';

		printf(
			'<span class="wpcpm-people__name">%s</span>',
			esc_html( self::member_name( $member ) )
		);

		printf( ' <span class="wpcpm-people__email">%s</span>', esc_html( $member->user_email ) );

		if ( $is_contact ) {
			$mark = self::mark_words( true );

			printf(
				' <span class="wpcpm-people__mark" title="%1$s">%2$s</span>',
				esc_attr( $mark['title'] ),
				esc_html( $mark['words'] )
			);
		}

		printf( ' <span class="wpcpm-people__level-name">%s</span>', esc_html( self::level_label( WPCPM_Institution_Members::level_of( $member ) ) ) );

		printf( ' <span class="wpcpm-people__facts">%s</span>', esc_html( self::facts_line( $member ) ) );

		if ( $can_change ) {
			self::render_remove_form( $member, $members, $name, $is_self, $is_contact, $origin );
		}

		echo '</li>';
	}

	/**
	 * The contact the program records name, who holds no account here.
	 *
	 * **A representative of the institution, not of this site.** The card answers "who speaks
	 * for this school", and until now it answered it with the accounts alone - so a school
	 * whose contact has never signed in read as having nobody, three lines under a header
	 * naming that person. Two of the forty-two confirmed institutions have an account; every
	 * other page said zero.
	 *
	 * The row carries no control, because there is nothing here to remove: it is a fact about
	 * the program's records, and it goes away by itself the moment somebody adds the account,
	 * since the address then matches a member and `holds_address()` suppresses this row.
	 *
	 * The status is stated rather than implied. A row that named the person and stopped would
	 * read as access, which is the one thing it is not; and where the address is missing from
	 * the base and only a name is known, that name may in fact belong to one of the accounts
	 * above under a different address. Forty-one of the forty-two carry both, so the pairing
	 * is reliable in practice and the wording does not overclaim where it is not.
	 *
	 * The mark and its tooltip are the member row's, in the same words: the row says who the
	 * program writes to and that it is a person rather than an account.
	 *
	 * @param string $record_id The institution whose screen is drawn, for the note.
	 * @param string $name      The contact's name as the program records hold it, or ''.
	 * @param string $email     The contact's address as the program records hold it, or ''.
	 *                          Only Administrators reach this screen, so the note is the full one where it applies.
	 */
	private static function render_contact_row( $record_id, $name, $email ) {
		$name  = trim( (string) $name );
		$email = trim( (string) $email );

		echo '<li class="wpcpm-people__member wpcpm-people__member--contact">';

		printf(
			'<span class="wpcpm-people__name">%s</span>',
			esc_html( '' !== $name ? $name : __( 'Name not recorded', 'wpcredits-program-manager' ) )
		);

		if ( '' !== $email ) {
			printf( ' <span class="wpcpm-people__email">%s</span>', esc_html( $email ) );
		}

		$mark = self::mark_words( false );

		printf(
			' <span class="wpcpm-people__mark" title="%1$s">%2$s</span>',
			esc_attr( $mark['title'] ),
			esc_html( $mark['words'] )
		);

		printf(
			' <span class="wpcpm-people__facts wpcpm-people__status">%s</span>',
			esc_html( self::contact_note( $record_id, $email, true ) )
		);

		echo '</li>';
	}

	/**
	 * The contact row's note, one sentence for both drawings (S1, 1.123.99). When the contact's address belongs to an
	 * account that was removed from THIS school and still exists (`former_members_of()`), "no account on this site yet"
	 * would be untrue, so the note says the account is no longer among the school's people, to a reader who may change
	 * the list or manages the program (`$full`); any other reader, a tutor among them, is told only that the records name
	 * the person (fix round F1). When that account is now a live member of another school it cannot be added again, and
	 * every reader reads the first sentence alone (F2). In every other case it is today's sentence. Nothing of that
	 * account is printed.
	 *
	 * @param string $record_id The institution the row is drawn for.
	 * @param string $email     The contact's address as the program records hold it, or ''.
	 * @param bool   $full      Whether the reader may change the list or manages the program.
	 * @return string Plain words, unescaped.
	 */
	private static function contact_note( $record_id, $email, $full ) {
		$former = self::former_at( $record_id, $email );

		if ( null === $former ) {
			return __( 'Named in the program records, with no account on this site yet. An Administrator can add one so they can see this page.', 'wpcredits-program-manager' );
		}

		if ( ! $full || WPCPM_Institution_Members::is_member( $former ) ) {
			return __( 'Named in the program records.', 'wpcredits-program-manager' );
		}

		return __( 'Named in the program records. Their account is no longer among this institution\'s people. An Administrator can add them again.', 'wpcredits-program-manager' );
	}

	/**
	 * The Remove control, or Leave on the viewer's own row.
	 *
	 * The nonce is keyed to the subject account and to nothing else: one member's Remove
	 * button is not a token for removing another. The institution is not in the form at all,
	 * because the handler reads it from the subject's own stamp.
	 *
	 * @param WP_User   $member     The account the control acts on.
	 * @param WP_User[] $members    Every live member, for the count the confirm names.
	 * @param string    $name       Institution name, as printed.
	 * @param bool      $is_self    Whether the viewer is removing themselves.
	 * @param bool      $is_contact Whether this row holds the institution's contact address.
	 * @param string    $origin     `RETURN_ADMIN` from the manager screen, '' from the dashboard.
	 */
	private static function render_remove_form( WP_User $member, array $members, $name, $is_self, $is_contact, $origin ) {
		$others = max( 0, count( $members ) - 1 );

		echo '<form class="wpcpm-people__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_REMOVE_MEMBER . '_' . (int) $member->ID );
		echo self::hidden_html( self::remove_fields( $member, $origin ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in hidden_html().

		// In wp-admin only core's button classes dress a button, as they do Re-add and Add account
		// there; on the dashboard the card's own class is the one its stylesheet dresses.
		// Each row's button reads the same, so it names its member for a screen reader (Scan release 2, INS-15), as the
		// dashboard's controls do.
		printf(
			'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></button>',
			esc_attr( self::RETURN_ADMIN === $origin ? 'button button-secondary wpcpm-people__remove' : 'wpcpm-people__remove' ),
			esc_attr( self::confirm_text( $member, $name, $is_self, $is_contact, $others ) ),
			esc_html( self::remove_label( $is_self ) ),
			esc_html( self::member_name( $member ) )
		);

		echo '</form>';
	}

	/**
	 * The flag that sends a press made on the Institutions screen back to the view it was made on.
	 *
	 * A flag and never a URL: `finish()` rebuilds the destination from it and from the institution
	 * the outcome is about, so no form can send a manager anywhere else.
	 */
	private static function render_return_field() {
		printf( '<input type="hidden" name="wpcpm_from" value="%s" />', esc_attr( self::RETURN_ADMIN ) );
	}

	/**
	 * What the confirm says.
	 *
	 * The wording the design spec fixes, in four cases: removing somebody while others
	 * remain, removing the last member, leaving while others remain, and leaving as the last
	 * member, which is allowed and warned about rather than refused. It names the person, the
	 * institution and that the account is kept, because a removal that read as a deletion is
	 * the one somebody would undo by creating a second account. The Administrators are told
	 * when nobody is left, and the two sentences about the last member say so; the members
	 * themselves are emailed in no case, which the card's own first sentence says.
	 *
	 * A fifth sentence is added on the row that holds the institution's contact address. That
	 * is the whole of what the contact mark does now: the control it used to take away left an
	 * institution whose contact had left unrepairable from either surface, and the address
	 * matters to a program manager, not to the fence. So it is said, not enforced: the program
	 * keeps writing to the address until an Administrator changes the contact.
	 *
	 * @param WP_User $member     The account the control acts on.
	 * @param string  $name       Institution name, as printed.
	 * @param bool    $is_self    Whether the viewer is removing themselves.
	 * @param bool    $is_contact Whether this row holds the institution's contact address.
	 * @param int     $others     How many members would be left.
	 * @return string
	 */
	private static function confirm_text( WP_User $member, $name, $is_self, $is_contact, $others ) {
		$who  = '' !== trim( (string) $member->display_name ) ? $member->display_name : $member->user_login;
		$note = $is_contact
			? ' ' . __( 'The program will go on writing to this address as the institution\'s contact until an Administrator changes it.', 'wpcredits-program-manager' )
			: '';

		if ( $is_self && 0 === (int) $others ) {
			return sprintf(
				/* translators: %s: institution name. */
				__( 'You are the last member of %s. Leave anyway? Nobody will be left who can act for it on this site, the Administrators will be told, and your account is kept.', 'wpcredits-program-manager' ),
				$name
			) . $note;
		}

		if ( $is_self ) {
			return sprintf(
				/* translators: 1: institution name, 2: number of other members. */
				_n(
					'Leave %1$s on this site? You will lose access to its students, the other %2$s member keeps access, and your account is kept.',
					'Leave %1$s on this site? You will lose access to its students, the other %2$s members keep access, and your account is kept.',
					(int) $others,
					'wpcredits-program-manager'
				),
				$name,
				number_format_i18n( (int) $others )
			) . $note;
		}

		if ( 0 === (int) $others ) {
			return sprintf(
				/* translators: 1: member name, 2: institution name. */
				__( 'Remove %1$s\'s access to %2$s\'s students on this site? Nobody will be left who can act for the institution, the Administrators will be told, and the account is kept.', 'wpcredits-program-manager' ),
				$who,
				$name
			) . $note;
		}

		return sprintf(
			/* translators: 1: member name, 2: institution name, 3: number of other members. */
			_n(
				'Remove %1$s\'s access to %2$s\'s students on this site? The other %3$s member keeps access, and the account is kept.',
				'Remove %1$s\'s access to %2$s\'s students on this site? The other %3$s members keep access, and the account is kept.',
				(int) $others,
				'wpcredits-program-manager'
			),
			$who,
			$name,
			number_format_i18n( (int) $others )
		) . $note;
	}

	/**
	 * How a member came by their access, and since when.
	 *
	 * Facts for people, never a fence: the policy reads the stamp and the flag and nothing
	 * here. A membership written before the facts were recorded says so rather than guessing
	 * at a date it does not have.
	 *
	 * @param WP_User $member The account.
	 * @return string
	 */
	private static function facts_line( WP_User $member ) {
		$facts = self::facts_parts( $member );

		return '' === $facts['day'] ? sprintf( $facts['format'], $facts['how'] ) : sprintf( $facts['format'], $facts['how'], $facts['day'] );
	}

	/**
	 * The level of a membership, in words.
	 *
	 * @param string $level One of `WPCPM_Institution_Members::levels()`.
	 * @return string
	 */
	public static function level_label( $level ) {
		return WPCPM_Institution_Members::LEVEL_TUTOR === $level
			? __( 'Tutor', 'wpcredits-program-manager' )
			: __( 'Representative', 'wpcredits-program-manager' );
	}

	/**
	 * The way a membership came about, in words.
	 *
	 * A server-held list, matched against the ways the members module knows. A value it does
	 * not know is named as unrecorded rather than printed raw, because the stamp is shown to
	 * the school and a slug is not an answer.
	 *
	 * Public since the institution's history words a member row with it (`WPCPM_Institution_History`),
	 * so the card and the history cannot say it two ways.
	 *
	 * @param string $how One of `WPCPM_Institution_Members::hows()`.
	 * @return string
	 */
	public static function how_label( $how ) {
		$labels = array(
			// Once the site keeps the record the run that adds a member by itself syncs with nothing: the Institutions check.
			WPCPM_Institution_Members::HOW_PROVISIONED => class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				? __( 'Added by the Institutions check', 'wpcredits-program-manager' )
				: __( 'Added by the institutions sync', 'wpcredits-program-manager' ),
			WPCPM_Institution_Members::HOW_APPROVED    => __( 'Added when the application was approved', 'wpcredits-program-manager' ),
			WPCPM_Institution_Members::HOW_MANAGER     => __( 'Added by an Administrator', 'wpcredits-program-manager' ),
			WPCPM_Institution_Members::HOW_INVITED     => __( 'Joined by invitation', 'wpcredits-program-manager' ),
			WPCPM_Institution_Members::HOW_LEGACY      => __( 'Added before memberships were recorded', 'wpcredits-program-manager' ),
		);

		return isset( $labels[ $how ] ) ? $labels[ $how ] : __( 'How this access was given was not recorded', 'wpcredits-program-manager' );
	}

	/**
	 * The reason a membership ended, in words, in the voice of `how_label()`.
	 *
	 * The card itself shows no former member's reason, so these are the words the institution's
	 * history gives a removed member's row (`WPCPM_Institution_History`). A value it does not know
	 * is named as unrecorded rather than printed raw, for the reason `how_label()` gives.
	 *
	 * @param string $reason One of `WPCPM_Institution_Members::reasons()`.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			WPCPM_Institution_Members::REASON_REMOVED => __( 'Their access was removed', 'wpcredits-program-manager' ),
			WPCPM_Institution_Members::REASON_LEFT    => __( 'They removed their own access', 'wpcredits-program-manager' ),
			// Once the site keeps the record (release 2), a school leaves the active stages on its Partnership card or in the
			// sync's revoke phase, which then works from the site's list (the trial's round, T5).
			WPCPM_Institution_Members::REASON_REVOKED => class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				? __( 'Ended when the institution left the active stages', 'wpcredits-program-manager' )
				: __( 'Ended by the institutions sync', 'wpcredits-program-manager' ),
		);

		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : __( 'Why this access ended was not recorded', 'wpcredits-program-manager' );
	}

	/*
	 * The manager backstop
	 * --------------------------------------------------------------------
	 */

	/**
	 * The backstop for one institution: its Manage members view on the Institutions screen's
	 * Accounts tab (`manager_url()`).
	 *
	 * Live members with the same facts the school sees, former members with a Re-add, whether
	 * the address Airtable holds belongs to a member, and the Add account form. Every form here
	 * posts `RETURN_ADMIN`, so its handler lands back on this block, on the anchor it carries,
	 * and the outcome prints at its top (`render_messages()`): the members' own, and the
	 * invitations'. The Institutions screen draws no invitation control; that channel is printed
	 * here because a post carrying `wpcpm_from=admin` lands here all the same
	 * (`WPCPM_Institution_Invite::finish()`).
	 *
	 * Two questions, and they are not the same one. The capability says which screen this is:
	 * the backstop is a manager's block on the Institutions screen and a member who reached it
	 * is drawn nothing, because the Add account form it carries is a manager's control and not
	 * a school's. The policy then says whether this record may be acted on at all, and on what
	 * ground, which is the answer the handlers below record in the log. Asking the capability
	 * alone was how the three manager paths came to be the only ones in the module that never
	 * reached `decide()`.
	 *
	 * @param string $record_id Airtable institution record ID.
	 */
	public static function render_manager( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return;
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_MANAGE_MEMBERS,
			WPCPM_Institution_Policy::subject_institution( $record_id )
		);

		if ( empty( $decision['allowed'] ) ) {
			return;
		}

		$members = WPCPM_Institution_Members::members_of( $record_id );
		$former  = WPCPM_Institution_Members::former_members_of( $record_id );
		$name    = self::institution_name( $record_id );
		$contact = self::contact_email( $record_id );
		$viewer  = get_current_user_id();

		// The same row the dashboard card draws, so one heading means one thing on both
		// screens. The gap line further down is what this screen adds to it: there it is
		// followed by the form that closes the gap.
		$contact_name  = self::contact_person( $record_id );
		$contact_shown = ( '' !== $contact || '' !== $contact_name )
			&& ! self::holds_address( $members, $contact );

		printf( '<div class="wpcpm-people wpcpm-people--admin" id="%s">', esc_attr( self::ANCHOR ) );

		printf(
			'<h3 class="wpcpm-people__title">%1$s <span class="wpcpm-people__count">%2$s</span></h3>',
			esc_html__( 'Representatives and tutors', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( self::head_count( $members ) ) )
		);

		self::render_messages( $record_id );

		if ( $members || $contact_shown ) {
			echo '<ul class="wpcpm-people__list">';

			foreach ( $members as $member ) {
				// Every row carries its control, the contact's included: the decision above is
				// what allows them, a refusal having returned before this loop. This block is
				// the backstop for exactly the case a suppressed control created, an institution
				// whose contact has left and whose row nobody could act on.
				self::render_member( $member, $members, $name, $contact, $viewer, true, self::RETURN_ADMIN );
			}

			if ( $contact_shown ) {
				self::render_contact_row( $record_id, $contact_name, self::contact_email_raw( $record_id ) );
			}

			echo '</ul>';
		}

		if ( empty( $members ) ) {
			printf(
				'<p class="wpcpm-people__empty wpcpm-warning">%s</p>',
				esc_html__( 'Nobody can act for this institution on this site. Nobody at the school can see their own students, answer for the agreement, or be written to here.', 'wpcredits-program-manager' )
			);
		}

		if ( '' !== $contact && ! self::holds_address( $members, $contact ) ) {
			printf(
				'<p class="wpcpm-people__contact-gap">%s</p>',
				esc_html(
					sprintf(
						// Once the site keeps the record the contact is the institution's own (1.123.102).
						class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
							/* translators: %s: the institution's contact email. */
							? __( '%s is the institution\'s contact, and no member holds that address. Add it below if that person should see the school\'s students here.', 'wpcredits-program-manager' )
							/* translators: %s: the contact email Airtable holds. */
							: __( 'Airtable names %s as the contact, and no member holds that address. Add it below if that person should see the school\'s students here.', 'wpcredits-program-manager' ),
						self::contact_email_raw( $record_id )
					)
				)
			);
		}

		self::render_former( $former, $record_id );
		self::render_add_form( $record_id );

		printf(
			'<p class="wpcpm-people__note">%s</p>',
			esc_html__( 'Pending invitations do not appear on this screen. They are on the institution\'s own dashboard, where they can be resent or canceled.', 'wpcredits-program-manager' )
		);

		self::render_read_line( self::index_read() );

		echo '</div>';
	}

	/**
	 * The outcome of a press that landed on the Manage members view of a record the pipeline index
	 * no longer holds, on its own: that view draws no block, so without this the outcome, an Add
	 * account or a Re-add refused because a sync dropped the record among them, would wait in user
	 * meta for the next block, which prints it only if the record has come back by then.
	 *
	 * In the block's box and on its anchor, the one the landing names, and only when there is
	 * something to say: an empty box would read as a block with nothing in it. Both channels are
	 * taken either way, as the block takes them.
	 *
	 * @param string $record_id The record ID the view's address names.
	 */
	public static function render_outcome( $record_id ) {
		ob_start();
		self::render_messages( $record_id );
		$said = (string) ob_get_clean();

		if ( '' === $said ) {
			return;
		}

		printf( '<div class="wpcpm-people wpcpm-people--admin" id="%s">', esc_attr( self::ANCHOR ) );
		echo $said; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by the two outcome printers, each of which escapes what it prints.
		echo '</div>';
	}

	/**
	 * The outcome of the last press for one institution on both channels a press on its Manage
	 * members view can leave: the members' own, and the invitations', whose handler lands a post
	 * carrying `wpcpm_from=admin` on the view as well.
	 *
	 * @param string $record_id The institution the outcome has to be about to be printed.
	 */
	private static function render_messages( $record_id ) {
		self::render_message( $record_id );
		WPCPM_Institution_Invite::render_message( $record_id );
	}

	/**
	 * Former members, each with a Re-add.
	 *
	 * The list is the `_was` stamp the members module keeps, which is why a removal is one
	 * click to undo and why nothing here asks the form who used to be a member.
	 *
	 * @param WP_User[] $former    Former members, from `former_members_of()`.
	 * @param string    $record_id Airtable institution record ID.
	 */
	private static function render_former( array $former, $record_id ) {
		if ( empty( $former ) ) {
			return;
		}

		printf( '<h4 class="wpcpm-people__subtitle">%s</h4>', esc_html__( 'Former members', 'wpcredits-program-manager' ) );
		echo '<ul class="wpcpm-people__list wpcpm-people__list--former">';

		foreach ( $former as $member ) {
			echo '<li class="wpcpm-people__member">';
			printf(
				'<span class="wpcpm-people__name">%1$s</span> <span class="wpcpm-people__email">%2$s</span>',
				esc_html( '' !== trim( (string) $member->display_name ) ? $member->display_name : $member->user_login ),
				esc_html( $member->user_email )
			);

			echo '<form class="wpcpm-people__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION_READD . '_' . (int) $member->ID );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_READD ) );
			printf( '<input type="hidden" name="member" value="%d" />', (int) $member->ID );
			printf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record_id ) );
			self::render_return_field();
			printf(
				'<button type="submit" class="button button-secondary">%1$s<span class="screen-reader-text"> %2$s</span></button>',
				esc_html__( 'Re-add', 'wpcredits-program-manager' ),
				esc_html( self::member_name( $member ) )
			);
			echo '</form>';
			echo '</li>';
		}

		echo '</ul>';
	}

	/**
	 * The Add account form.
	 *
	 * Name and email, and a sentence saying what it refuses: an address that already has an
	 * account is adopted only when that account was a member of this institution or is a
	 * mentor. Anything else is somebody's account to explain, and adopting it would hand a
	 * school a person who never agreed to act for them.
	 *
	 * Both labels are shown, the placeholders only examples beside them, and a refused press comes
	 * back with the name and the address as they were typed (1.123.58, INS-14).
	 *
	 * @param string $record_id Airtable institution record ID.
	 */
	private static function render_add_form( $record_id ) {
		$kept  = WPCPM_Flash::kept( self::KEPT_ADD . $record_id );
		$typed = static function ( $field ) use ( $kept ) {
			return isset( $kept['values'][ $field ] ) && is_scalar( $kept['values'][ $field ] ) ? (string) $kept['values'][ $field ] : '';
		};

		printf( '<h4 class="wpcpm-people__subtitle">%s</h4>', esc_html__( 'Add an account', 'wpcredits-program-manager' ) );

		echo '<form class="wpcpm-people__form wpcpm-people__form--add" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_ADD_ACCOUNT . '_' . $record_id );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_ADD_ACCOUNT ) );
		printf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record_id ) );
		self::render_return_field();

		printf(
			'<label for="wpcpm-people-name-%1$s">%2$s</label>',
			esc_attr( $record_id ),
			esc_html__( 'Name', 'wpcredits-program-manager' )
		);
		printf(
			'<input type="text" id="wpcpm-people-name-%1$s" name="name" value="%3$s" placeholder="%2$s" />',
			esc_attr( $record_id ),
			esc_attr__( 'Name', 'wpcredits-program-manager' ),
			esc_attr( $typed( 'name' ) )
		);

		printf(
			'<label for="wpcpm-people-email-%1$s">%2$s</label>',
			esc_attr( $record_id ),
			esc_html__( 'Email address', 'wpcredits-program-manager' )
		);
		printf(
			'<input type="email" id="wpcpm-people-email-%1$s" name="email" value="%3$s" placeholder="%2$s" required />',
			esc_attr( $record_id ),
			esc_attr__( 'Email address', 'wpcredits-program-manager' ),
			esc_attr( $typed( 'email' ) )
		);

		printf(
			'<button type="submit" class="button button-primary">%s</button>',
			esc_html__( 'Add account', 'wpcredits-program-manager' )
		);

		printf(
			'<p class="description">%s</p>',
			esc_html__( 'A new account is created with a random password and sent an invitation. An address that already has an account is only adopted when that account was a member of this institution or is a mentor.', 'wpcredits-program-manager' )
		);

		echo '</form>';
	}

	/*
	 * Handlers
	 * --------------------------------------------------------------------
	 */

	/**
	 * Remove a member, or leave.
	 *
	 * The nonce is keyed to the subject account, so a token for removing one person is not a
	 * token for removing another; the subject is read before it because the key names it. The
	 * institution comes from the subject's own stamp and never from the form, so a member of
	 * B posting a member of A's user ID is decided against A and refused with the one message.
	 * Removing the last member is allowed: the warning is in the confirm, and `detach()` tells
	 * the program managers.
	 *
	 * The outcome is queued for the institution it happened to, so the card that draws it is
	 * the one whose list changed. On the self path it is queued only when the person leaving
	 * will still be shown a card to read it on, which a member no longer is: see `finish()`.
	 */
	public static function handle_remove_member() {
		$member_id = WPCPM_Request::posted_id( 'member' );

		check_admin_referer( self::ACTION_REMOVE_MEMBER . '_' . $member_id );

		// The subject says whose institution this is. Reading it from the request would be the
		// same check with a stranger's answer.
		$record = WPCPM_Institution_Members::institution_of( $member_id );

		// A membership that has already ended has no live stamp, so the subject is the
		// institution it LEFT, from the `_was` stamp the members class keeps for exactly this
		// kind of afterwards. The fence is asked about that institution all the same: whether
		// somebody's access has ended is a fact about that institution's People card, and a
		// stranger posting user IDs must not learn it.
		$was     = '' === $record ? trim( (string) get_user_meta( $member_id, WPCPM_Institution_Members::META_RECORD_ID_WAS, true ) ) : '';
		$subject = '' !== $record ? $record : $was;

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_MANAGE_MEMBERS,
			WPCPM_Institution_Policy::subject_institution( $subject )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		if ( '' === $record ) {
			// Nothing to detach, and nothing to be quiet about: two people pressing Remove on
			// the same row is ordinary, and the second deserves an answer where they pressed.
			self::finish( 'ended', '', $was );
		}

		$actor   = get_current_user_id();
		$is_self = ( (int) $actor === (int) $member_id );
		$reason  = $is_self ? WPCPM_Institution_Members::REASON_LEFT : WPCPM_Institution_Members::REASON_REMOVED;
		$result  = WPCPM_Institution_Members::detach( $member_id, $reason, $actor );

		if ( is_wp_error( $result ) ) {
			self::finish( 'error', $result->get_error_message(), $record );
		}

		if ( ! $is_self ) {
			self::finish( 'removed', '', $record );
		}

		// Leaving ends the viewer's own membership, so the card refuses to draw for them on the
		// next request and a queued "You have left this institution" would sit in user meta
		// until some later membership greeted them with it. Asked of the policy rather than
		// assumed, because a program manager who is also a member still reads the card and
		// still deserves the sentence. Whoever cannot read it is told by the page they land
		// on, which says their account is not linked to an institution.
		$still = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_VIEW_ROSTER,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		self::finish( empty( $still['allowed'] ) ? '' : 'left', '', $record );
	}

	/**
	 * The manager backstop: create an account for an institution, or adopt one.
	 *
	 * Capability, then nonce, then the policy, in that order (spec 5.4): the capability says
	 * this is the manager's backstop, the nonce says the request was meant for this institution,
	 * and `decide()` says whether the record may be acted on at all, so a refusal here is the
	 * policy's one refusal and not a bespoke one. (`attach()` derives the audit row's ground from
	 * the actor itself; the decision is asked for the refusal path, not to feed the log.) The
	 * nonce is keyed to the record, as Re-add's and Remove's are to the member, so the record is
	 * read before the nonce is checked, only to name it; nothing is done with it until both checks
	 * have passed.
	 *
	 * An address that already has an account is refused unless that account was a member of
	 * this institution or is a mentor: found by email with no membership is a conflict and not
	 * a match, and adopting a student's or an administrator's account would mail a password
	 * link to somebody who never asked for one. `attach()` makes the rest of the identity
	 * rules; this handler does not repeat them.
	 */
	public static function handle_add_account() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$record = WPCPM_Request::posted_text( 'record' );

		check_admin_referer( self::ACTION_ADD_ACCOUNT . '_' . $record );

		// Shape, then the policy, then the state of the record. The hidden field is written by
		// the block the button sits in, so a value that is not a record ID at all is a forged
		// or a broken form and is answered with the one refusal, as every other bad subject in
		// this module is. Deciding before the index is checked keeps the decision about a
		// well-formed institution, which is what the log reads.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_MANAGE_MEMBERS,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		// What an earlier refusal kept is stale once the form is posted again (1.123.58).
		WPCPM_Flash::forget( self::KEPT_ADD . $record );

		// An institution the site has never read cannot acquire members. `attach()` refuses it
		// too; saying it here names the sync as the fix rather than leaving a generic error.
		if ( ! WPCPM_Institutions_Index::has( $record ) ) {
			self::refuse_add( 'unknown-record', '', $record );
		}

		$email = sanitize_email( WPCPM_Request::posted_text( 'email' ) );
		$name  = WPCPM_Request::posted_text( 'name' );

		if ( ! is_email( $email ) ) {
			self::refuse_add( 'bad-email', '', $record );
		}

		$existing = get_user_by( 'email', $email );
		$user_id  = 0;

		if ( $existing instanceof WP_User && $existing->exists() ) {
			// Named before the conflict, because it is not one: a manager who adds the address
			// that is already on the list above deserves to be told that, not told their
			// colleague's account is a stranger's.
			if ( self::is_member( $existing, $record ) ) {
				self::refuse_add( 'already', '', $record );
			}

			$adoptable = self::was_member( $existing, $record )
				|| WPCPM_Roles::user_has_role( $existing, WPCPM_Roles::ROLE_MENTOR );

			if ( ! $adoptable ) {
				self::refuse_add( 'conflict', $existing->user_login, $record );
			}

			$user_id = (int) $existing->ID;
		} else {
			$login   = self::unique_login( $email, $name );
			$created = WPCPM_Roles::insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 24, true, true ),
					'display_name' => '' !== $name ? $name : $login,
					'nickname'     => '' !== $name ? $name : $login,
					'role'         => WPCPM_Roles::ROLE_INSTITUTION,
				)
			);

			if ( is_wp_error( $created ) ) {
				self::refuse_add( 'error', $created->get_error_message(), $record );
			}

			$user_id = (int) $created;
		}

		$attached = WPCPM_Institution_Members::attach( $user_id, $record, WPCPM_Institution_Members::HOW_MANAGER, get_current_user_id() );

		if ( is_wp_error( $attached ) ) {
			self::refuse_add( 'error', $attached->get_error_message(), $record );
		}

		// Queued rather than sent, like every other invitation: the queue is what the mail log
		// and the stop control are built on. What comes back is how many were actually queued,
		// and it is 0 for an adopted mentor or a re-added former member, because `queue_invites()`
		// drops anybody already carrying an invited stamp and `attach()` never clears one. The
		// message says which of the two happened rather than promising mail that will not be
		// sent; see `render_message()` for why the stamp is not cleared to force one.
		// And 0 when the queue's lock was taken by another request, which `queue_was_busy()` tells
		// apart (the fix wave of 1.123.58): the message then says nothing was queued.
		$invited = (int) WPCPM_Mail::queue_invites( array( $user_id ) );

		self::finish( $invited ? 'added' : ( WPCPM_Mail::queue_was_busy() ? 'added-busy' : 'added-known' ), $email, $record );
	}

	/**
	 * The manager backstop: put a former member back.
	 *
	 * Capability, then nonce, then the policy, for the reason `handle_add_account()` gives.
	 *
	 * Which institution they were a member of is read from the members module's own list of
	 * former members, not from the form: a re-add can only return somebody to where they were.
	 * `attach()` clears the `_was` stamp when it is this institution, so the account stops
	 * counting as a former member in the same breath.
	 */
	public static function handle_readd() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$member_id = WPCPM_Request::posted_id( 'member' );

		check_admin_referer( self::ACTION_READD . '_' . $member_id );

		$record = WPCPM_Request::posted_text( 'record' );

		// Shape, policy, state, in the order `handle_add_account()` explains.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_MANAGE_MEMBERS,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		if ( ! WPCPM_Institutions_Index::has( $record ) ) {
			self::finish( 'unknown-record', '', $record );
		}

		$member = get_user_by( 'id', $member_id );

		if ( ! $member instanceof WP_User || ! $member->exists() || ! self::was_member( $member, $record ) ) {
			self::finish( 'not-former', '', $record );
		}

		$attached = WPCPM_Institution_Members::attach( $member_id, $record, WPCPM_Institution_Members::HOW_MANAGER, get_current_user_id(), 0, WPCPM_Institution_Members::former_level_of( $member_id ) );

		if ( is_wp_error( $attached ) ) {
			self::finish( 'error', $attached->get_error_message(), $record );
		}

		// 0 for anybody who has been invited before, which a former member almost always has:
		// their password still works and nothing is sent. The message says so.
		// Or 0 when the queue's lock was taken, which the message says too (the fix wave of 1.123.58).
		$invited = (int) WPCPM_Mail::queue_invites( array( $member_id ) );

		self::finish( $invited ? 'readded' : ( WPCPM_Mail::queue_was_busy() ? 'readded-busy' : 'readded-known' ), $member->user_email, $record );
	}

	/*
	 * Shared parts
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether an account's membership of this institution has ended.
	 *
	 * Asked of the members module, which owns the `_was` stamp, and answered by user ID: no
	 * institution ID is compared here, because comparisons of those belong to the policy and
	 * to nowhere else.
	 *
	 * @param WP_User $user      The account.
	 * @param string  $record_id Airtable institution record ID.
	 * @return bool
	 */
	private static function was_member( WP_User $user, $record_id ) {
		foreach ( WPCPM_Institution_Members::former_members_of( $record_id ) as $former ) {
			if ( $former instanceof WP_User && (int) $former->ID === (int) $user->ID ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an account is a live member of this institution.
	 *
	 * Asked of the members module for the same reason `was_member()` is, and answered by user
	 * ID: the institution IDs are compared where every other one in this module is, which is
	 * inside the policy.
	 *
	 * @param WP_User $user      The account.
	 * @param string  $record_id Airtable institution record ID.
	 * @return bool
	 */
	private static function is_member( WP_User $user, $record_id ) {
		foreach ( WPCPM_Institution_Members::members_of( $record_id ) as $member ) {
			if ( $member instanceof WP_User && (int) $member->ID === (int) $user->ID ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether any live member holds an address.
	 *
	 * Compared lowercased and trimmed on both sides: addresses are not case-sensitive, and the
	 * Airtable value regularly arrives with a space on the end.
	 *
	 * @param WP_User[] $members Live members.
	 * @param string    $address Lowercased, trimmed address.
	 * @return bool
	 */
	private static function holds_address( array $members, $address ) {
		foreach ( $members as $member ) {
			if ( $member instanceof WP_User && strtolower( trim( (string) $member->user_email ) ) === $address ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A free username for a new institution account.
	 *
	 * The local part of the address, or the name when that leaves nothing usable. An
	 * institution contact has no WordPress.org handle to borrow, which is the one thing the
	 * students sync can fall back on, so the address is the only stable source here.
	 *
	 * @param string $email The address the account is created with.
	 * @param string $name  The contact's name, as typed.
	 * @return string
	 */
	public static function unique_login( $email, $name ) {
		$base = strtolower( (string) strstr( (string) $email, '@', true ) );
		$base = preg_replace( '/[^a-z0-9._\-]/', '', $base );

		if ( '' === $base ) {
			$base = sanitize_user( (string) $name, true );
		}

		$base = sanitize_user( $base, true );

		if ( '' === $base ) {
			$base = 'institution';
		}

		$login = $base;
		$n     = 1;

		while ( username_exists( $login ) ) {
			++$n;
			$login = $base . $n;
		}

		return $login;
	}

	/**
	 * The institution's name as printed, or its record ID.
	 *
	 * The index keeps the name as Airtable stores it, trailing space and all; every renderer
	 * trims. A record the index has not read yet is named by its ID rather than by nothing,
	 * so a confirm never says "Remove Anna's access to 's students".
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return string
	 */
	private static function institution_name( $record_id ) {
		$row  = WPCPM_Institutions_Index::row( $record_id );
		$name = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';

		return '' !== $name ? $name : (string) $record_id;
	}

	/**
	 * The contact's name as Airtable holds it, or ''.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return string
	 */
	private static function contact_person( $record_id ) {
		$row = WPCPM_Institutions_Index::row( $record_id );

		return is_array( $row ) && isset( $row['contact_person'] ) ? trim( (string) $row['contact_person'] ) : '';
	}

	/**
	 * The address Airtable holds for the institution, lowercased for comparison.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return string
	 */
	private static function contact_email( $record_id ) {
		return strtolower( self::contact_email_raw( $record_id ) );
	}

	/**
	 * When the pipeline index was last read.
	 *
	 * @return int Unix time, or 0 when no sync has written the index yet.
	 */
	private static function index_read() {
		$index = WPCPM_Institutions_Index::read();

		return isset( $index['read'] ) ? (int) $index['read'] : 0;
	}

	/**
	 * The address Airtable holds for the institution, as it is printed.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @return string
	 */
	private static function contact_email_raw( $record_id ) {
		$row = WPCPM_Institutions_Index::row( $record_id );

		return is_array( $row ) && isset( $row['contact_email'] ) ? trim( (string) $row['contact_email'] ) : '';
	}

	/**
	 * Where this card's two halves came from.
	 *
	 * Two sources in one card: the institution's name and the contact address are as the last
	 * sync read them, the memberships are as they are right now. Saying only one of the two
	 * would let the stale half look as fresh as the live one. The time is printed in the
	 * site's date and time formats, as every date on the dashboard is.
	 *
	 * @param int $read Unix time the pipeline index was read, or 0 for never.
	 */
	private static function render_read_line( $read ) {
		$read = (int) $read;

		// On the shared parts the line is a muted intro, its moment whole (Stage B, Task 20); the words are today's.
		if ( self::parts() ) {
			$line = WPCPM_UI::intro(
				'',
				'muted',
				'',
				$read
					? sprintf(
						/* translators: 1: date and time, 2: human-readable time difference. */
						esc_html__( 'The institution\'s details were read on %1$s (%2$s ago). The people above are as they are right now.', 'wpcredits-program-manager' ),
						WPCPM_UI::whole( WPCPM_Dates::moment( $read ) ),
						esc_html( human_time_diff( $read, time() ) )
					)
					: esc_html__( 'The institution\'s details have not been read from the program records yet. The people above are as they are right now.', 'wpcredits-program-manager' )
			);

			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part; the html is built of escaped pieces.

			return;
		}

		if ( ! $read ) {
			printf(
				'<p class="wpcpm-institution__read wpcpm-people__read">%s</p>',
				esc_html__( 'The institution\'s details have not been read from the program records yet. The people above are as they are right now.', 'wpcredits-program-manager' )
			);

			return;
		}

		printf(
			'<p class="wpcpm-institution__read wpcpm-people__read">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: human-readable time difference. */
					__( 'The institution\'s details were read on %1$s (%2$s ago). The people above are as they are right now.', 'wpcredits-program-manager' ),
					WPCPM_Dates::moment( $read ),
					human_time_diff( $read, time() )
				)
			)
		);
	}

	/**
	 * The one-shot outcome of the last thing somebody pressed, on the card it happened to.
	 *
	 * A flash rather than a query argument, so a reload does not say "That person no longer
	 * has access" a second time about a removal that happened once.
	 *
	 * The flash names the institution it is about, and a block for another institution draws
	 * nothing. `WPCPM_Flash::take()` memoizes per request, so a screen drawing the backstop
	 * under every pipeline row used to print one manager's outcome under all 106 of them,
	 * every one of which read as a fact about that school. The record is what makes it one
	 * message, on one card, and every path in this file names one. A flash carrying no record
	 * is one this plugin wrote before it did: it is taken, so it cannot sit in user meta, and
	 * it is not printed, because there is no card it is known to be about.
	 *
	 * Two of the outcomes say no invitation was sent. `WPCPM_Mail::queue_invites()` drops
	 * anybody already carrying an invited stamp and `attach()` never clears one, so an
	 * adopted mentor and a re-added former member are not mailed. Clearing the stamp to force
	 * one was the other way out and is not taken: the stamp is the record that an invitation
	 * was sent, `never_invited()` and the bulk invite are built on it, and the mail itself is
	 * `wp_new_user_notification()`, a set-your-password message that an account with a working
	 * password does not need. So the message tells the truth instead.
	 *
	 * @param string $record_id The institution whose card is being drawn.
	 */
	private static function render_message( $record_id ) {
		$said = self::message_for( $record_id );

		if ( null === $said ) {
			return;
		}

		if ( self::parts() ) {
			echo self::message_html( $said ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.

			return;
		}

		// The conflict names the account inside its sentence (1.123.58, INS-14): linked to its
		// profile for an Administrator, its name alone for anybody else.
		$conflict = 'conflict' === $said['status'];

		if ( $conflict ) {
			printf(
				'<p class="wpcpm-people__message is-%1$s" role="status">%2$s</p>',
				esc_attr( $said['tone'] ),
				sprintf( esc_html( $said['text'] ), self::account_named( $said['detail'] ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sentence is escaped here, and account_named() escapes what it returns.
			);

			return;
		}

		printf(
			'<p class="wpcpm-people__message is-%1$s" role="status">%2$s%3$s</p>',
			esc_attr( $said['tone'] ),
			esc_html( $said['text'] ),
			'' === $said['detail'] ? '' : ' ' . esc_html( $said['detail'] )
		);
	}

	/**
	 * The card's outcome on the shared parts, the shell's own message in the sentence's tone (Stage B, Task 20): the
	 * account an address already belongs to as its name and its address, raw, which the shell escapes and places; every
	 * other sentence as text with what it adds.
	 *
	 * @param array $said What `message_for()` answered.
	 * @return string Escaped markup.
	 */
	private static function message_html( array $said ) {
		$conflict = 'conflict' === $said['status'];

		return WPCPM_Dashboard_Card::message( $said['tone'], $conflict || '' === $said['detail'] ? $said['text'] : $said['text'] . ' ' . $said['detail'], 'wpcpm-people__message', '', $conflict ? self::account_parts( $said['detail'] ) : array() );
	}

	/**
	 * The card's outcomes: each status a handler of this class leaves, its tone and its sentence.
	 *
	 * @return array<string, array{0: string, 1: string}> Status to tone and sentence.
	 */
	private static function messages() {
		return array(
			'removed'        => array( 'success', __( 'That person no longer has access to this institution. Their account is kept.', 'wpcredits-program-manager' ) ),
			'left'           => array( 'success', __( 'You have left this institution. You no longer see its students, and your account is kept.', 'wpcredits-program-manager' ) ),
			'ended'          => array( 'info', __( 'Nothing to remove: that person\'s access had already ended.', 'wpcredits-program-manager' ) ),
			'added'          => array( 'success', __( 'The account was added and an invitation is queued.', 'wpcredits-program-manager' ) ),
			'added-known'    => array( 'success', __( 'The account was added. No new invitation was queued: it has either been invited before or is already waiting in the queue.', 'wpcredits-program-manager' ) ),
			'readded'        => array( 'success', __( 'That former member has access again, and an invitation is queued.', 'wpcredits-program-manager' ) ),
			'readded-known'  => array( 'success', __( 'That former member has access again. No new invitation was queued: their account has either been invited before or is already waiting in the queue.', 'wpcredits-program-manager' ) ),
			// The queue's lock was taken by another request, so nothing was queued (the fix wave of 1.123.58).
			'added-busy'     => array( 'success', __( 'The account was added.', 'wpcredits-program-manager' ) . ' ' . __( 'The invitation could not be queued: the queue was busy. Send it from the account\'s row.', 'wpcredits-program-manager' ) ),
			'readded-busy'   => array( 'success', __( 'That former member has access again.', 'wpcredits-program-manager' ) . ' ' . __( 'The invitation could not be queued: the queue was busy. Send it from the account\'s row.', 'wpcredits-program-manager' ) ),
			'already'        => array( 'error', __( 'That account is already a member of this institution. It is on the list above.', 'wpcredits-program-manager' ) ),
			'conflict'       => array(
				'error',
				/* translators: %s: the name of the account that already uses the address, linked to its profile for an Administrator. */
				__( 'An account already uses that address: %s. Nothing was created.', 'wpcredits-program-manager' ),
			),
			'bad-email'      => array( 'error', __( 'That is not an address WordPress can create an account with.', 'wpcredits-program-manager' ) ),
			// Once the site keeps the record no sync can bring a school the list does not hold (1.123.102).
			'unknown-record' => array(
				'error',
				class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
					? __( 'That institution is not among the site\'s institutions.', 'wpcredits-program-manager' )
					: __( 'That institution is not in the pipeline index. Run the institutions sync, then try again.', 'wpcredits-program-manager' ),
			),
			'not-former'     => array( 'error', __( 'That account is not a former member of this institution, so there is nothing to put back.', 'wpcredits-program-manager' ) ),
			'error'          => array( 'error', __( 'That could not be done.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The account a refusal is about, by its name, as HTML: a link to its profile when the reader
	 * may edit it (`get_edit_user_link()` answers '' for anybody else), the name alone otherwise.
	 *
	 * @param string $login The account's login, as the refusal recorded it.
	 * @return string Escaped HTML.
	 */
	private static function account_named( $login ) {
		$named = self::account_parts( $login );

		return '' === $named['url'] ? esc_html( $named['words'] ) : sprintf( '<a href="%1$s">%2$s</a>', esc_url( $named['url'] ), esc_html( $named['words'] ) );
	}

	/**
	 * The account a refusal is about, in its two parts, plain: its name (its login when the account is gone or has no name)
	 * and the address of its profile, '' for a reader who may not edit it. `account_named()` builds today's markup from
	 * them; the shared parts hand them to the shell's message, which escapes them (Stage B, Task 20).
	 *
	 * @param string $login The account's login, as the refusal recorded it.
	 * @return array{words: string, url: string}
	 */
	private static function account_parts( $login ) {
		$user = get_user_by( 'login', (string) $login );

		if ( ! $user instanceof WP_User ) {
			return array(
				'words' => (string) $login,
				'url'   => '',
			);
		}

		return array(
			'words' => '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_login,
			'url'   => (string) get_edit_user_link( (int) $user->ID ),
		);
	}

	/**
	 * Refuse an Add account that got past the nonce and the policy: keep the name and the address as
	 * they were typed, for the one drawing of the form that follows, then leave the refusal.
	 *
	 * @param string $status Outcome slug.
	 * @param string $detail What the message adds.
	 * @param string $record The institution the form is for.
	 */
	private static function refuse_add( $status, $detail, $record ) {
		WPCPM_Flash::keep(
			self::KEPT_ADD . $record,
			array(
				'name'  => WPCPM_Request::posted_text( 'name' ),
				'email' => WPCPM_Request::posted_text( 'email' ),
			)
		);

		self::finish( $status, $detail, $record, true );
	}

	/**
	 * Record the outcome and return to the page the control was on.
	 *
	 * The destination is rebuilt here from a flag rather than taken from the request, so no
	 * form can bounce a manager somewhere else. `admin` is the Institutions screen, at the
	 * Manage members view of the institution the outcome is about (`manager_url()`), the list
	 * the press changed; anything else is the institution dashboard, reached as an array
	 * callable so this file loads and its tests run whether or not the dashboard shell has
	 * landed yet. On the dashboard an administrator comes back to the institution the outcome
	 * is about, through the switcher argument, because `resolve_institution()` would otherwise
	 * put them on the first institution with a member; that argument is added for a viewer who
	 * holds `CAP_MANAGE` and for nobody else, and the institution is the subject's own, never
	 * the switcher a form posted.
	 *
	 * **This does not return.** Every call to it ends the request, which is why a refusal in a
	 * handler above reads as one line and not as an early return with a branch around it.
	 *
	 * The record travels with the outcome so the card that prints it is the one whose list
	 * changed. Every caller has one but one: a manager's Remove of an account that holds no
	 * membership, live or ended, passes '' (`handle_remove_member()`), an outcome no card
	 * prints, which lands on the Accounts tab (`manager_url()`); a record that is not even
	 * well-formed is refused before it reaches here. An empty status queues nothing at all: a
	 * message nobody will be shown is a message that stays in user meta until it surprises
	 * somebody, and the one path that ends without a reader (leaving) says so by passing ''.
	 *
	 * @param string $status Outcome slug, one of the keys `render_message()` knows, or ''
	 *                       to say nothing at all.
	 * @param string $detail What the message adds: an address, a username, an error.
	 * @param string $record The institution the outcome is about.
	 * @param bool   $refused Whether it is a refused Add an account, whose form keeps what was typed.
	 */
	private static function finish( $status, $detail, $record, $refused = false ) {
		if ( '' !== (string) $status ) {
			WPCPM_Flash::set(
				self::FLASH,
				array(
					'status' => $status,
					'detail' => $detail,
					'record' => trim( (string) $record ),
				)
			);
		}

		$where = WPCPM_Request::posted_key( 'wpcpm_from' );

		if ( self::RETURN_ADMIN === $where ) {
			wp_safe_redirect( self::manager_url( $record, self::ANCHOR ) );
			exit;
		}

		// A refused Add an account at its form, which is drawn open there; every other outcome at the card's head.
		wp_safe_redirect( self::card_url( $record ) . '#' . ( $refused ? self::ADD_ID : self::ANCHOR ) );
		exit;
	}

	/**
	 * The institution dashboard a press made on the card comes back to, at the People page of the Your institution
	 * view: the reader's own, or for an Administrator the institution they were viewing.
	 *
	 * Public, because the tutor list's two handlers (`WPCPM_Institution_Tutors`) land on the same card.
	 *
	 * @param string $record Airtable institution record ID.
	 * @return string The address, with no anchor.
	 */
	public static function card_url( $record ) {
		$manage = WPCPM_Mentors_Sync::is_record_id( $record ) && current_user_can( WPCPM_Roles::CAP_MANAGE );

		// The page that draws the card and the tutor list (`card_url()`), without its anchor: the callers add their own.
		if ( class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
			$url = (string) strtok( WPCPM_Institutions_Dashboard::card_url( 'people', $manage ? trim( (string) $record ) : '' ), '#' );

			if ( '' !== $url ) {
				return $url;
			}
		}

		$url = self::dashboard_url();

		if ( $manage ) {
			$url = add_query_arg( array( WPCPM_Institution_Roster::ARG_VIEW => trim( (string) $record ) ), $url );
		}

		return $url;
	}

	/**
	 * One institution's Manage members view: the Institutions screen's Accounts tab with the
	 * institution in its address, where `render_manager()` is drawn.
	 *
	 * Public, because three things send a manager there: the People card's link, this class's
	 * `finish()` and the invitations' (`WPCPM_Institution_Invite::finish()`). The address is
	 * written out rather than asked of the module: `admin_url()` is an instance method on
	 * `WPCPM_Module` and the registry owns the instance, so building one here to read a
	 * constant string would be the longer way round. A value that is no record ID names no
	 * view, so it answers the Accounts tab itself, whose list a manager goes on from.
	 *
	 * Once the Institutions screen has moved, it is this card on the school's own page.
	 *
	 * @param string $record_id Airtable institution record ID.
	 * @param string $anchor    An anchor on the Manage members view; the school's page opens at this card.
	 * @return string
	 */
	public static function manager_url( $record_id, $anchor = '' ) {
		$record_id = trim( (string) $record_id );

		return WPCPM_Admin_Redirects::institutions( 'accounts', WPCPM_Mentors_Sync::is_record_id( $record_id ) ? array( 'wpcpm_institution' => $record_id ) : array(), '', (string) $anchor );
	}

	/**
	 * The institution dashboard, or the front page while it does not exist.
	 *
	 * @return string
	 */
	private static function dashboard_url() {
		if ( class_exists( 'WPCPM_Institutions_Dashboard' ) && method_exists( 'WPCPM_Institutions_Dashboard', 'page_url' ) ) {
			$url = (string) call_user_func( array( 'WPCPM_Institutions_Dashboard', 'page_url' ) );

			if ( '' !== $url ) {
				return $url;
			}
		}

		return home_url( '/' );
	}
}
