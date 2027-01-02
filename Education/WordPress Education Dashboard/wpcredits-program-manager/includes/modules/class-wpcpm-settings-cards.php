<?php
/**
 * The cards of the Settings page: the program's own settings, twenty-four cards with a Save each.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws one card at a time: its fields, what its last Save said, and its Save.
 *
 * **A card is a set of `WPCPM_Settings::scopes()`.** Its form names the set, and the save reads that set
 * alone, so a card's Save never changes what another card holds. Every setting of the set has its control on
 * the card: a save reads a box it does not receive as unticked. One set is empty, `partners-page`: its Save publishes a
 * page, and it has a form only while there is something to press.
 *
 * **It does not know where it is drawn.** `WPCPM_Settings_View` draws the cards on the Administrator
 * Dashboard, and in wp-admin while the dashboard has no page. Only the look of a message differs there.
 */
final class WPCPM_Settings_Cards {

	/** The handle of the stylesheet and of the script. */
	const STYLE = 'wpcpm-settings';

	/**
	 * The cards by group, each group a page, in the order of the links. The first two hold what an Administrator changes
	 * most.
	 */
	const GROUPS = array(
		'forms'        => array( 'public-forms' ),
		'emails'       => array( 'who-is-emailed', 'student-mentor-emails', 'mail-contact' ),
		'students'     => array( 'students-on-program', 'student-report-card', 'quiet-students' ),
		'mentors'      => array( 'mentor-applications', 'mentors-on-program', 'mentor-check', 'mentor-check-slack', 'mentor-check-profiles', 'mentor-check-airtable' ),
		'institutions' => array( 'school-accounts', 'agreements-reports' ),
		'areas'        => array( 'areas' ),
		'sponsors'     => array( 'sponsor-accounts', 'sponsor-tools', 'community-events', 'sponsor-tiers', 'partners-page' ),
		'help'         => array( 'need-help', 'ai-mentor', 'answer-models' ),
	);

	/**
	 * The cards that start closed, each with its values in its head (`phrase()`): their pages are too long with every card
	 * open. One opens by itself when its last Save has something to say.
	 */
	const FOLDED = array( 'quiet-students', 'mentor-check-profiles', 'sponsor-tools', 'community-events', 'sponsor-tiers', 'answer-models' );

	/** The one setting of a card that may not be empty (`WPCPM_Settings::never_blank()`), by card: its default goes back in. */
	const NEVER_BLANK = array(
		'students-on-program' => 'student_statuses',
		'answer-models'       => 'handbook_model',
	);

	/** The anchors old links name that are no card's own, and the card each means now. */
	const OLD_ANCHORS = array( 'cohort-planning' => 'mentors-on-program' );

	/** The id of the field that takes a country's name; the region's is the same with `-region`. */
	const COUNTRY_FIELD = 'wpcpm-country-add';

	/**
	 * A country that was just refused: why, its name as typed, and its region. Empty texts when none was.
	 *
	 * @var string[]
	 */
	private static $country = array( '', '', '' );

	/**
	 * What the last Save of the card being drawn refused, and what was typed for it, each by its setting.
	 *
	 * @var array{problems: array<string, string>, values: array<string, mixed>}
	 */
	private static $kept = array(
		'problems' => array(),
		'values'   => array(),
	);

	/**
	 * The settings of the card being drawn that its last Save has something to say about, so the list each is in opens.
	 *
	 * @var string[]
	 */
	private static $noted = array();

	/**
	 * The controls the card has drawn so far: setting => array( 'id', 'label' ), which a message about a setting
	 * names and links to.
	 *
	 * @var array<string, array{id: string, label: string}>
	 */
	private static $drawn = array();

	/**
	 * The cards' names, by set, in the page's order.
	 *
	 * @return array<string, string>
	 */
	public static function titles() {
		return array(
			'public-forms'          => __( 'Public forms', 'wpcredits-program-manager' ),
			'who-is-emailed'        => __( 'Who is emailed', 'wpcredits-program-manager' ),
			'student-mentor-emails' => __( 'Emails to students and mentors', 'wpcredits-program-manager' ),
			'mail-contact'          => __( 'Contact address in emails', 'wpcredits-program-manager' ),
			'students-on-program'   => __( 'Students on the program', 'wpcredits-program-manager' ),
			'student-report-card'   => __( 'Student Report Card', 'wpcredits-program-manager' ),
			'quiet-students'        => __( 'Quiet students', 'wpcredits-program-manager' ),
			'mentor-applications'   => __( 'Mentor applications', 'wpcredits-program-manager' ),
			'mentors-on-program'    => __( 'Mentors on the program', 'wpcredits-program-manager' ),
		) + WPCPM_Mentor_Checker_Cards::titles() + array(
			'school-accounts'       => __( 'Institution accounts', 'wpcredits-program-manager' ),
			'agreements-reports'    => __( 'Agreements and reports', 'wpcredits-program-manager' ),
			'areas'                 => __( 'Areas of responsibility', 'wpcredits-program-manager' ),
			'sponsor-accounts'      => __( 'Sponsors\' accounts and offers', 'wpcredits-program-manager' ),
			'sponsor-tools'         => __( 'Tools from our sponsors', 'wpcredits-program-manager' ),
			'community-events'      => __( 'WordPress community events', 'wpcredits-program-manager' ),
			'sponsor-tiers'         => __( 'Sponsor tiers', 'wpcredits-program-manager' ),
			'partners-page'         => __( 'Partners page', 'wpcredits-program-manager' ),
			'need-help'             => __( 'Need help?', 'wpcredits-program-manager' ),
			'ai-mentor'             => __( 'AI Mentor', 'wpcredits-program-manager' ),
			'answer-models'         => __( 'How answers are made', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The groups' names, in the order of the links.
	 *
	 * @return array<string, string>
	 */
	public static function group_titles() {
		return array(
			'forms'        => __( 'Public forms', 'wpcredits-program-manager' ),
			'emails'       => __( 'Who is emailed', 'wpcredits-program-manager' ),
			'students'     => __( 'Students', 'wpcredits-program-manager' ),
			'mentors'      => __( 'Mentors', 'wpcredits-program-manager' ),
			'institutions' => __( 'Institutions', 'wpcredits-program-manager' ),
			'areas'        => __( 'Areas', 'wpcredits-program-manager' ),
			'sponsors'     => __( 'Sponsors', 'wpcredits-program-manager' ),
			'help'         => __( 'Need help? and AI Mentor', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The group a card is in.
	 *
	 * @param string $set A card.
	 * @return string A key of `GROUPS`, '' for no card.
	 */
	public static function group_of( $set ) {
		foreach ( self::GROUPS as $group => $sets ) {
			if ( in_array( $set, $sets, true ) ) {
				return $group;
			}
		}

		return '';
	}

	/**
	 * Whether a set of settings is one of the cards.
	 *
	 * @param string $set A key of `WPCPM_Settings::scopes()`.
	 * @return bool
	 */
	public static function is_card( $set ) {
		return isset( self::titles()[ (string) $set ] );
	}

	/**
	 * The cards a group's page draws now: all of the group's, without the one about the mentors in Airtable once the
	 * site keeps their record.
	 *
	 * @param string $group A key of `GROUPS`.
	 * @return string[]
	 */
	public static function sets( $group ) {
		return array_values( array_diff( self::GROUPS[ $group ], self::site_keeps_people() ? array( WPCPM_Mentor_Checker_Cards::AIRTABLE ) : array() ) );
	}

	/**
	 * A card's anchor on the page. The areas keep the one the links to them have always had.
	 *
	 * @param string $set A card.
	 * @return string
	 */
	public static function anchor( $set ) {
		return 'areas' === $set ? WPCPM_Institution_Areas::ANCHOR : 'wpcpm-settings-' . sanitize_key( (string) $set );
	}

	/**
	 * What a card is for, in a sentence under its name.
	 *
	 * @param string $set A card.
	 * @return string
	 */
	private static function lead( $set ) {
		$leads = array(
			'public-forms'          => __( 'Which forms on the site people outside the program can send. A closed form says on its page that it is closed.', 'wpcredits-program-manager' ),
			'who-is-emailed'        => __( 'Who gets an email when something new arrives, and after how many days the site reminds them.', 'wpcredits-program-manager' ),
			'student-mentor-emails' => __( 'Which emails the site sends to them by itself.', 'wpcredits-program-manager' ),
			'mail-contact'          => __( 'The address every email names for questions, in its signature and footer.', 'wpcredits-program-manager' ),
			'students-on-program'   => __( 'Which statuses make a student current, which make a student past, and what happens to the account of a student who leaves.', 'wpcredits-program-manager' ),
			'student-report-card'   => __( 'What a student sees first after logging in.', 'wpcredits-program-manager' ),
			'quiet-students'        => __( 'Whether the site looks every day for students nobody has heard from, and after how many days a student counts as quiet.', 'wpcredits-program-manager' ),
			'mentor-applications'   => __( 'What happens after an application to mentor is approved.', 'wpcredits-program-manager' ),
			'mentors-on-program'    => __( 'Where a mentor lands after logging in, whether mentors are asked for their hours, how many students one mentor takes, and what happens when a mentor stops.', 'wpcredits-program-manager' ),
			'areas'                 => __( 'Which Administrator a new institution goes to: its country\'s first, then its region\'s.', 'wpcredits-program-manager' ),
			'school-accounts'       => __( 'What an institution\'s people can do here, and what happens when it leaves.', 'wpcredits-program-manager' ),
			'agreements-reports'    => __( 'Where the agreement\'s wording is, and when semester reports are drafted.', 'wpcredits-program-manager' ),
			'sponsor-accounts'      => __( 'What a sponsor\'s people see and keep, and the limits for logos and codes.', 'wpcredits-program-manager' ),
			'sponsor-tools'         => __( 'Where the sponsors\' live offers are shown, each with its claim button.', 'wpcredits-program-manager' ),
			'community-events'      => __( 'Whether students see the WordPress community\'s meetups, WordCamps and groups. Read from its public lists every day; nothing about a student is sent.', 'wpcredits-program-manager' ),
			'sponsor-tiers'         => __( 'Whether the sponsor tiers count, and from which day.', 'wpcredits-program-manager' ),
			'partners-page'         => __( 'The page on the site that lists the program\'s sponsors, and whether anybody can read it.', 'wpcredits-program-manager' ),
			'need-help'             => __( 'The question box of the site. People ask in their own words and get an answer written from the guides.', 'wpcredits-program-manager' ),
			'ai-mentor'             => __( 'The chat that helps students with their work on the program, from the same guides.', 'wpcredits-program-manager' ),
			'answer-models'         => __( 'The site finds the matching passages of the guides, the FAQ and the handbook, and sends them with the question to the AI provider, which writes the answer.', 'wpcredits-program-manager' ),
		) + WPCPM_Mentor_Checker_Cards::leads();

		return isset( $leads[ $set ] ) ? $leads[ $set ] : '';
	}

	/**
	 * What a card's Save changes, beside the button, where it is more than the fields say.
	 *
	 * @param string $set A card.
	 * @return string '' for a card whose fields say it all.
	 */
	private static function consequence( $set ) {
		$says = array(
			'public-forms'          => __( 'The forms on the site change as soon as you save.', 'wpcredits-program-manager' ),
			'who-is-emailed'        => __( 'It counts from the next email on. Saving sends nothing.', 'wpcredits-program-manager' ),
			'student-mentor-emails' => __( 'It counts from the next email on. Saving sends nothing.', 'wpcredits-program-manager' ),
			'mail-contact'          => __( 'It counts from the next email on. Saving sends nothing.', 'wpcredits-program-manager' ),
			'ai-mentor'             => __( 'It applies from the next message on. If a change would cost students their AI Mentor notes, you are asked first.', 'wpcredits-program-manager' ),
			'answer-models'         => __( 'It applies from the next question on. If the provider does not offer the model, students lose the AI Mentor until you save one that it offers.', 'wpcredits-program-manager' ),
		);

		return isset( $says[ $set ] ) ? $says[ $set ] : '';
	}

	/**
	 * A card's first line, with the link to its page's part of the guide at its end, where it takes no line of its own.
	 *
	 * @param string $set A card.
	 * @return string Escaped markup.
	 */
	private static function lead_html( $set ) {
		$link = WPCPM_Guide_Jobs::link( 'settings-' . self::group_of( $set ), self::titles()[ $set ] );

		return esc_html( self::lead( $set ) ) . ( '' === $link ? '' : ' ' . $link );
	}

	/**
	 * Over the regions and the countries: whom a change is for, and where the Administrator of an institution that has one
	 * is changed, while that page is there (`WPCPM_Institution_Talks_View::shown()`).
	 *
	 * @return string Escaped markup.
	 */
	private static function areas_html() {
		$talks = class_exists( 'WPCPM_Institution_Talks_View' ) && WPCPM_Institution_Talks_View::shown()
			? (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Institution_Talks::VIEW_TALKS )
			: '';

		if ( '' === $talks ) {
			return esc_html__( 'A change counts for institutions that arrive from now on, and for those that have no Administrator yet. One that already has an Administrator keeps them.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: the link to the page, named Partnerships. */
			esc_html__( 'A change counts for institutions that arrive from now on, and for those that have no Administrator yet. One that already has an Administrator keeps them: change that in %s.', 'wpcredits-program-manager' ),
			'<a href="' . esc_url( add_query_arg( WPCPM_Institution_Talks_View::ARG_WHO, WPCPM_Institution_Talks_View::ALL, $talks ) ) . '">' . esc_html__( 'Partnerships', 'wpcredits-program-manager' ) . '</a>'
		);
	}

	/**
	 * What a card that starts closed holds, for its head.
	 *
	 * @param string $set      A card of `FOLDED`.
	 * @param array  $settings Current settings.
	 * @return string
	 */
	private static function phrase( $set, array $settings ) {
		if ( 'answer-models' === $set ) {
			return WPCPM_Help_Folds::answers_said();
		}

		if ( 'quiet-students' === $set ) {
			$modes = self::quiet_modes();
			$mode  = isset( $modes[ $settings['student_flags_mode'] ] ) ? $settings['student_flags_mode'] : 'off';

			if ( 'off' === $mode ) {
				/* translators: %s: Off. */
				return sprintf( __( 'Daily list: %s', 'wpcredits-program-manager' ), $modes['off']['label'] );
			}

			/* translators: 1: Preview or On, 2: a number of days, 7 or more. */
			return sprintf( __( 'Daily list: %1$s, after %2$s days', 'wpcredits-program-manager' ), $modes[ $mode ]['label'], number_format_i18n( (int) $settings['student_quiet_days'] ) );
		}

		if ( WPCPM_Mentor_Checker_Cards::PROFILES === $set ) {
			return WPCPM_Mentor_Checker_Cards::phrase( $settings );
		}

		if ( 'community-events' === $set ) {
			return WPCPM_Community_Events_Card::phrase( $settings );
		}

		if ( 'sponsor-tiers' === $set ) {
			if ( empty( $settings['sponsor_tiers_live'] ) ) {
				return __( 'Not in use', 'wpcredits-program-manager' );
			}

			/* translators: %s: a date. */
			return sprintf( __( 'In use, grace date %s', 'wpcredits-program-manager' ), WPCPM_Sponsor_Tiers::format_day( (string) $settings['sponsor_tier_grace_until'] ) );
		}

		$where = ( ! empty( $settings['tools_students'] ) ? 1 : 0 ) + ( ! empty( $settings['tools_mentors'] ) ? 2 : 0 );
		$says  = array(
			__( 'Shown nowhere', 'wpcredits-program-manager' ),
			__( 'Shown on the Student Report Card', 'wpcredits-program-manager' ),
			__( 'Shown on the Mentor Report Card', 'wpcredits-program-manager' ),
			__( 'Shown on the Student Report Card and the Mentor Report Card', 'wpcredits-program-manager' ),
		);

		return $says[ $where ];
	}

	/**
	 * The row of links to the pages of Settings, the one shown marked.
	 *
	 * @param string $shown A key of `GROUPS`.
	 * @return string Escaped markup.
	 */
	private static function links( $shown ) {
		$items = array();

		foreach ( self::group_titles() as $group => $title ) {
			$items[] = array(
				'label'   => $title,
				'href'    => WPCPM_Settings_View::group_url( $group ),
				'current' => $group === $shown,
			);
		}

		if ( WPCPM_Settings_View::on_dashboard() ) {
			$items[] = array(
				'label'   => self::checks_title(),
				'href'    => WPCPM_Settings_View::checks_url(),
				'current' => WPCPM_Settings_View::PAGE_CHECKS === $shown,
			);
		}

		return WPCPM_UI::pages(
			array(
				'label' => __( 'Settings', 'wpcredits-program-manager' ),
				'items' => $items,
			)
		);
	}

	/**
	 * Draw one group's page: the row of links to all of them, and its cards.
	 *
	 * The names of the pages are the row of links', so the group's heading is for a screen reader, which reads the cards'
	 * under it.
	 *
	 * @param string $group A key of `GROUPS`.
	 */
	public static function render_page( $group ) {
		WPCPM_UI::register_assets();
		wp_enqueue_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/settings.css', array( WPCPM_UI::STYLE ), WPCPM_VERSION );
		wp_enqueue_script( self::STYLE, WPCPM_PLUGIN_URL . 'assets/js/settings.js', array(), WPCPM_VERSION, true );
		// A link to a closed card opens it. The dashboard has the script already, wp-admin only from here.
		WPCPM_Dashboard_Card::enqueue_opener();

		printf(
			'<div class="wpcpm-settings" data-wpcpm-settings data-wpcpm-unsaved="%1$s" data-wpcpm-ask="%2$s" data-wpcpm-leave="%6$s" data-wpcpm-elsewhere="%3$s">%4$s<h2 class="screen-reader-text">%5$s</h2>',
			esc_attr__( 'Changed, not saved yet.', 'wpcredits-program-manager' ),
			/* translators: %s: the names of one or more cards of the Settings page, such as Quiet students. */
			esc_attr__( 'You also changed %s and did not save it. If you save this card now, that change is lost. Save this card only?', 'wpcredits-program-manager' ),
			esc_attr( (string) wp_json_encode( self::elsewhere( $group ) ) ),
			self::links( $group ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
			esc_html( self::group_titles()[ $group ] ),
			/* translators: %s: the names of one or more cards of the Settings page, such as Quiet students. */
			esc_attr__( 'You changed %s and did not save it. If you go on now, that change is lost. Go on?', 'wpcredits-program-manager' )
		);
		self::render_moved( $group );

		if ( 'help' === $group ) {
			// The one page with more on it than cards: what is wrong, over them, and the folds beside them.
			WPCPM_Help_Settings::render();
		} else {
			foreach ( self::sets( $group ) as $set ) {
				self::render( $set );
			}
		}

		echo '</div>';
	}

	/**
	 * The name of the page that holds no setting: what the site checks about itself.
	 *
	 * @return string
	 */
	public static function checks_title(): string {
		return __( 'Site checks', 'wpcredits-program-manager' );
	}

	/**
	 * Draw the page Site checks: the row of links to all the pages, and the cards the dashboard hands it, open.
	 *
	 * @param callable $cards Prints the cards.
	 */
	public static function render_checks( callable $cards ): void {
		printf(
			'<div class="wpcpm-settings">%1$s<h2 class="screen-reader-text">%2$s</h2>%3$s</div>',
			self::links( WPCPM_Settings_View::PAGE_CHECKS ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
			esc_html( self::checks_title() ),
			WPCPM_Dashboard_Card::view( $cards ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the cards.
		);
	}

	/**
	 * Where the cards that are not on a page are, by the anchor a link names.
	 *
	 * The server never sees an address's anchor, so an old link to the areas, which names the old Institutions tab and the
	 * areas' anchor, arrives at the Institutions page. The script then opens the page that has the card.
	 *
	 * @param string $shown The group shown.
	 * @return array<string, string> Anchor => address.
	 */
	private static function elsewhere( $shown ) {
		$places = array();

		foreach ( array_keys( self::GROUPS ) as $group ) {
			foreach ( $group === $shown ? array() : self::sets( $group ) as $set ) {
				$places[ self::anchor( $set ) ] = WPCPM_Settings_View::card_url( $set );
			}
		}

		foreach ( self::OLD_ANCHORS as $anchor => $set ) {
			$places[ $anchor ] = WPCPM_Settings_View::card_url( $set );
		}

		return $places;
	}

	/**
	 * What a form of an old tab was told, over the cards that hold its settings now.
	 *
	 * @param string $group A key of `GROUPS`.
	 */
	private static function render_moved( $group ) {
		$from = WPCPM_Flash::peek( 'settings-scope' );

		if ( ! is_string( $from ) || ! isset( WPCPM_Settings_Screen::MOVED_TABS[ $from ] ) || WPCPM_Settings_Screen::MOVED_TABS[ $from ] !== $group ) {
			return;
		}

		$outcome  = (string) WPCPM_Flash::take( 'settings' );
		$messages = WPCPM_Settings_Screen::settings_messages( (string) WPCPM_Flash::take( 'settings-scope' ) );

		if ( isset( $messages[ $outcome ] ) ) {
			self::say( $messages[ $outcome ][0], $messages[ $outcome ][1] );
		}
	}

	/**
	 * Draw one card: its name, what it is for, what its last Save said, its form and its Save.
	 *
	 * The fields are drawn before the messages are printed, though they stand under them: a message about a
	 * setting names it and links to its control, and only the drawn card knows both.
	 *
	 * @param string $set A card.
	 */
	public static function render( $set ) {
		if ( ! self::is_card( $set ) ) {
			return;
		}

		$settings    = WPCPM_Settings::get();
		self::$kept  = WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( $set ) );
		self::$noted = self::noted_of( $set );
		self::$drawn = array();
		$title       = self::titles()[ $set ];
		$folds       = in_array( $set, self::FOLDED, true );
		$answers     = 'answer-models' === $set;
		$news        = array() !== self::$noted || WPCPM_Flash::peek( 'settings-scope' ) === $set || ( $answers && WPCPM_Help_Folds::has_news() );

		ob_start();
		self::render_fields( $set, $settings );
		$fields = (string) ob_get_clean();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in each part and in render_fields().
		echo WPCPM_UI::card_open(
			array(
				'id'     => self::anchor( $set ),
				'title'  => $title,
				'names'  => 'wpcpm-settings__card',
				'folds'  => $folds,
				'phrase' => $folds ? self::phrase( $set, $settings ) : '',
				'open'   => $news,
			)
		);
		echo WPCPM_UI::intro( '', '', '', self::lead_html( $set ) );
		echo 'areas' === $set ? WPCPM_UI::intro( '', '', '', self::areas_html() ) : '';
		self::render_messages( $set );

		if ( $answers ) {
			WPCPM_Help_Folds::render_answers();
		}

		if ( 'partners-page' === $set && ! self::can_publish( $settings ) ) {
			// Nothing to press: the page is public, or cannot be.
			echo '<div class="wpcpm-settings__fields">' . $fields . '</div>';
		} else {
			WPCPM_Settings_Screen::open_settings_form( $set, true );
			echo $fields;
			echo WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label'   => __( 'Save', 'wpcredits-program-manager' ),
							'context' => $title,
						)
					),
				),
				self::consequence( $set )
			);
			// Empty until the card is changed: the script writes the words in, and a screen reader hears them.
			echo '<p class="wpcpm-settings__unsaved" role="status"></p>';
			echo '</form>';
		}

		// After the card's own form: a form cannot hold another, and the script reads the first as the card's.
		if ( $answers ) {
			WPCPM_Help_Folds::render_index();
		} elseif ( 'public-forms' === $set ) {
			self::added_languages();
			self::countries();
		}

		echo WPCPM_UI::card_close( $folds );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		self::$kept  = array(
			'problems' => array(),
			'values'   => array(),
		);
		self::$noted = array();
		self::$drawn = array();
	}

	/**
	 * The settings of a card its last Save has something to say about: refused, changed elsewhere meanwhile, or put back.
	 * Only looked at here; `render_messages()` reads them and says them.
	 *
	 * @param string $set A card, whose kept answers are in `$kept`.
	 * @return string[]
	 */
	private static function noted_of( $set ) {
		$changed = WPCPM_Flash::peek( WPCPM_Settings_Screen::kept_channel( $set ) );
		$noted   = array_merge( array_keys( self::$kept['problems'] ), is_array( $changed ) ? array_filter( $changed, 'is_string' ) : array() );

		if ( isset( self::NEVER_BLANK[ $set ] ) ) {
			$restored = WPCPM_Flash::peek( 'settings-defaults' );
			$noted    = array_merge( $noted, is_array( $restored ) ? array_intersect( array( self::NEVER_BLANK[ $set ] ), $restored ) : array() );
		}

		if ( 'students-on-program' === $set ) {
			$noted = array_merge(
				$noted,
				array() !== array_filter( (array) WPCPM_Flash::peek( 'settings-refused' ) ) ? array( 'student_statuses' ) : array(),
				array() !== array_filter( (array) WPCPM_Flash::peek( 'settings-past-refused' ) ) ? array( 'past_statuses' ) : array()
			);
		}

		return array_values( array_unique( $noted ) );
	}

	/**
	 * Whether the last Save of the card being drawn has something to say about a setting, so the list it is in opens.
	 *
	 * @param string $name The setting.
	 * @return bool
	 */
	public static function is_noted( $name ) {
		return in_array( $name, self::$noted, true );
	}

	/**
	 * A card's fields, by its set.
	 *
	 * @param string $set      A card.
	 * @param array  $settings Current settings.
	 */
	private static function render_fields( $set, array $settings ) {
		switch ( $set ) {
			case 'public-forms':
				self::public_forms( $settings );
				break;
			case 'who-is-emailed':
				self::who_is_emailed( $settings );
				break;
			case 'student-mentor-emails':
				self::student_mentor_emails( $settings );
				break;
			case 'mail-contact':
				self::mail_contact( $settings );
				break;
			case 'students-on-program':
				self::students_on_program( $settings );
				break;
			case 'student-report-card':
				self::student_report_card( $settings );
				break;
			case 'quiet-students':
				self::quiet_students( $settings );
				break;
			case 'mentor-applications':
				self::mentor_applications( $settings );
				break;
			case 'mentors-on-program':
				self::mentors_on_program( $settings );
				break;
			case 'areas':
				self::$drawn['institution_areas'] = array(
					'id'    => WPCPM_Institution_Areas::FIRST_FIELD,
					'label' => __( 'Areas of responsibility', 'wpcredits-program-manager' ),
				);

				self::$drawn['institution_regions'] = array(
					'id'    => WPCPM_Institution_Areas::MOVE_FIELD,
					'label' => __( 'Countries by region', 'wpcredits-program-manager' ),
				);

				WPCPM_Institution_Areas::render_fields( self::$noted );
				break;
			case 'school-accounts':
				self::school_accounts( $settings );
				break;
			case 'agreements-reports':
				self::agreements_reports( $settings );
				break;
			case 'sponsor-accounts':
				self::sponsor_accounts( $settings );
				break;
			case 'sponsor-tools':
				self::sponsor_tools( $settings );
				break;
			case 'community-events':
				WPCPM_Community_Events_Card::render_fields( $settings );
				break;
			case 'sponsor-tiers':
				self::sponsor_tiers( $settings );
				break;
			case 'partners-page':
				self::partners_page( $settings );
				break;
			case 'need-help':
				WPCPM_Help_Settings::need_help( $settings );
				break;
			case 'ai-mentor':
				WPCPM_Help_Settings::ai_mentor( $settings );
				break;
			case 'answer-models':
				WPCPM_Help_Settings::models( $settings );
				break;
			default:
				WPCPM_Mentor_Checker_Cards::render_fields( $set, $settings );
		}
	}

	/* ---- The cards' fields ---- */

	/**
	 * Public forms: the five forms side by side, each open or closed, and the institutions the registration
	 * form offers under them.
	 *
	 * @param array $settings Current settings.
	 */
	private static function public_forms( array $settings ) {
		$missing = __( 'Its page is missing: re-activate the plugin to recreate it. Nobody can open the form until then.', 'wpcredits-program-manager' );
		$forms   = array(
			'student_registrations_enabled' => array(
				'label'   => __( 'Student registration is open', 'wpcredits-program-manager' ),
				'hint'    => __( 'For students of an institution on the program.', 'wpcredits-program-manager' ),
				'page'    => class_exists( 'WPCPM_Student_Registration_Form' ) ? (string) WPCPM_Student_Registration_Form::page_url() : '',
				'missing' => $missing,
			),
			'student_interest_open'         => array(
				'label'   => __( 'Interest from students is open', 'wpcredits-program-manager' ),
				'hint'    => __( 'For students whose institution is not on the program yet.', 'wpcredits-program-manager' ),
				'page'    => class_exists( 'WPCPM_Student_Interest_Form' ) ? (string) WPCPM_Student_Interest_Form::page_url() : '',
				// The page is an editor's to make, so the line says how.
				'missing' => __( 'The form is on no published page yet. Add the Student Interest Form block to a page and publish it. Nobody can open the form until then.', 'wpcredits-program-manager' ),
			),
			'mentor_applications_enabled'   => array(
				'label'   => __( 'Mentor application is open', 'wpcredits-program-manager' ),
				'hint'    => __( 'For people who want to mentor.', 'wpcredits-program-manager' ),
				'page'    => class_exists( 'WPCPM_Mentor_Application_Form' ) ? (string) WPCPM_Mentor_Application_Form::page_url() : '',
				'missing' => $missing,
			),
			'applications_enabled'          => array(
				'label'   => __( 'Institution application is open', 'wpcredits-program-manager' ),
				'hint'    => __( 'For institutions that want to join the program.', 'wpcredits-program-manager' ),
				'page'    => class_exists( 'WPCPM_Institution_Application' ) ? (string) WPCPM_Institution_Application::page_url() : '',
				'missing' => $missing,
			),
			'sponsor_applications_enabled'  => array(
				'label'   => __( 'Sponsor application is open', 'wpcredits-program-manager' ),
				'hint'    => __( 'For companies that want to sponsor the program.', 'wpcredits-program-manager' ),
				'page'    => class_exists( 'WPCPM_Sponsor_Application' ) ? (string) WPCPM_Sponsor_Application::page_url() : '',
				'missing' => $missing,
			),
		);

		echo '<div class="wpcpm-settings__forms">';

		foreach ( $forms as $name => $form ) {
			echo '<div class="wpcpm-settings__form">';
			self::box( $name, $form['label'], $form['hint'], $settings );
			self::page_line( $form['page'], $form['missing'], $form['label'] );
			echo '</div>';
		}

		echo '</div>';

		self::ticks(
			'student_registration_stages',
			__( 'Institutions a student can choose', 'wpcredits-program-manager' ),
			__( 'The registration form lists the institutions at the stages ticked here. With none ticked, it says that registration is closed.', 'wpcredits-program-manager' ),
			isset( $settings['student_registration_stages'] ) ? (array) $settings['student_registration_stages'] : array(),
			WPCPM_Settings_Choices::institution_stages( $settings ),
			array( 'why' => WPCPM_Settings_Rows::typed( 'stages', self::plain( WPCPM_Settings_Choices::why_empty( 'institution_stages', $settings ) ) ) )
		);
	}

	/**
	 * The languages Administrators added from applications, each with the press that takes it off the forms again. With none
	 * there is nothing to say.
	 */
	private static function added_languages() {
		$added = WPCPM_Spoken_Languages::added();

		if ( array() === $added ) {
			return;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI and here.
		echo WPCPM_UI::heading( __( 'Added languages', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::intro( __( 'An Administrator added these from an application. The forms for mentors and institutions offer them too.', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::list_open();

		foreach ( $added as $name ) {
			$button = WPCPM_UI::button(
				array(
					'kind'    => 'quiet',
					'label'   => __( 'Take off the list', 'wpcredits-program-manager' ),
					'context' => $name,
					/* translators: %s: a language. */
					'confirm' => sprintf( __( 'Take %s off the list? The forms for mentors and institutions stop offering it. A record that has it keeps it.', 'wpcredits-program-manager' ), $name ),
				)
			);
			$form   = sprintf(
				'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"><input type="hidden" name="action" value="%3$s" />%4$s<input type="hidden" name="%5$s" value="%6$s" />%7$s</form>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Working', 'wpcredits-program-manager' ),
				esc_attr( WPCPM_Settings_Screen::LANGUAGE_ACTION ),
				WPCPM_UI::nonce( WPCPM_Settings_Screen::LANGUAGE_ACTION, '_wpnonce', false ),
				esc_attr( WPCPM_Spoken_Languages::FIELD ),
				esc_attr( $name ),
				$button
			);

			echo WPCPM_UI::row(
				array(
					'name'    => $name,
					'actions' => array( $form ),
				)
			);
		}

		echo WPCPM_UI::list_close();
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * What the last press that took an added language off came to.
	 *
	 * @param string $set The card.
	 * @return array[] None, or one message as `say()` takes it.
	 */
	private static function language_message( $set ) {
		$left = 'public-forms' === $set ? WPCPM_Flash::take( WPCPM_Settings_Screen::LANGUAGE_ACTION ) : '';

		if ( ! is_array( $left ) || 2 !== count( $left ) ) {
			return array();
		}

		switch ( $left[0] ) {
			case 'removed':
				/* translators: %s: a language. */
				return array( array( 'success', sprintf( __( '%s is off the list. The forms for mentors and institutions no longer offer it. A record that has it keeps it.', 'wpcredits-program-manager' ), $left[1] ), '' ) );
			case 'failed':
				return array( array( 'error', __( 'The site did not save the change, so the language is still on the list. Press Take off the list again.', 'wpcredits-program-manager' ), '' ) );
		}

		return array( array( 'warning', __( 'That language is not among the added ones, so nothing was changed.', 'wpcredits-program-manager' ), '' ) );
	}

	/**
	 * The countries on the forms: how many there are, the two fields that add one, and the added ones, each with the press
	 * that takes it off again.
	 */
	private static function countries() {
		list( $came, $name, $region ) = self::$country;

		$said    = self::country_problem( $came );
		$regions = array( '' => __( 'Choose a region', 'wpcredits-program-manager' ) ) + WPCPM_Institution_Areas::regions();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI and here.
		echo WPCPM_UI::heading( __( 'Countries on the forms', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::intro(
			sprintf(
				/* translators: %s: how many countries the forms offer. */
				__( 'The forms offer %s countries, and you can add one that is missing.', 'wpcredits-program-manager' ),
				number_format_i18n( count( WPCPM_Countries::options() ) )
			)
		);

		$fields = WPCPM_UI::side_by_side(
			array(
				WPCPM_UI::field(
					array(
						'id'      => self::COUNTRY_FIELD,
						'name'    => 'wpcpm_country',
						'label'   => __( 'Country', 'wpcredits-program-manager' ),
						'hint'    => __( 'Its name in English, as the forms should show it.', 'wpcredits-program-manager' ),
						'value'   => $name,
						'problem' => 'no-region' === $came ? '' : $said[1],
					)
				),
				WPCPM_UI::field(
					array(
						'type'    => 'select',
						'id'      => self::COUNTRY_FIELD . '-region',
						'name'    => 'wpcpm_region',
						'label'   => __( 'Region', 'wpcredits-program-manager' ),
						'hint'    => __( 'It decides which Administrator gets applications from institutions there.', 'wpcredits-program-manager' ),
						'options' => $regions,
						'value'   => $region,
						'problem' => 'no-region' === $came ? $said[1] : '',
					)
				),
			)
		);
		$button = WPCPM_UI::button(
			array(
				'kind'    => 'secondary',
				'label'   => __( 'Add to the list', 'wpcredits-program-manager' ),
				'context' => __( 'Countries on the forms', 'wpcredits-program-manager' ),
			)
		);

		echo self::country_form( WPCPM_Settings_Screen::COUNTRY_ADD_ACTION, $fields . WPCPM_UI::actions( array( $button ) ) );

		$added = WPCPM_Countries_Added::listed();
		$own   = WPCPM_Institution_Areas::areas()['countries'];

		if ( $added ) {
			echo WPCPM_UI::list_open();

			foreach ( $added as $key => $row ) {
				$press = WPCPM_UI::button(
					array(
						'kind'    => 'quiet',
						'label'   => __( 'Take off the list', 'wpcredits-program-manager' ),
						'context' => $row['name'],
						/* translators: %s: a country. */
						'confirm' => sprintf( __( 'Take %s off the list? The forms stop offering it. A record that has it keeps it.', 'wpcredits-program-manager' ), $row['name'] ),
					)
				);

				echo WPCPM_UI::row(
					array(
						'name'    => $row['name'],
						'facts'   => array_filter( array( $regions[ WPCPM_Institution_Areas::region_of( (string) $key ) ] ?? '', isset( $own[ $key ] ) && WPCPM_Institution_Areas::administrator_for( $key ) === $own[ $key ] ? __( 'Has its own Administrator', 'wpcredits-program-manager' ) : '' ) ),
						'actions' => array( self::country_form( WPCPM_Settings_Screen::COUNTRY_OFF_ACTION, '<input type="hidden" name="wpcpm_country" value="' . esc_attr( $key ) . '" />' . $press ) ),
					)
				);
			}

			echo WPCPM_UI::list_close();
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A form of the countries: its action and nonce around what it holds.
	 *
	 * @param string $action Its admin-post action, and its nonce's.
	 * @param string $holds  Its fields and its button, as markup.
	 * @return string Escaped markup.
	 */
	private static function country_form( $action, $holds ) {
		return sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"><input type="hidden" name="action" value="%3$s" />%4$s%5$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Working', 'wpcredits-program-manager' ),
			esc_attr( $action ),
			WPCPM_UI::nonce( $action, '_wpnonce', false ),
			$holds
		);
	}

	/**
	 * What was wrong with a country that was not added: the sentence of the message, and the one at its field.
	 *
	 * @param string $came What `WPCPM_Countries_Added::add()` answered.
	 * @return string[] Two sentences, or two empty ones.
	 */
	private static function country_problem( $came ) {
		switch ( $came ) {
			case 'no-name':
				return array( __( 'The country was not added: its name is missing.', 'wpcredits-program-manager' ), __( 'Type its name.', 'wpcredits-program-manager' ) );
			case 'letters':
				return array( __( 'The country was not added: its name holds a character a name cannot have.', 'wpcredits-program-manager' ), __( 'Use letters, spaces, hyphens, apostrophes, periods, commas and brackets.', 'wpcredits-program-manager' ) );
			case 'long':
				return array(
					__( 'The country was not added: its name is too long.', 'wpcredits-program-manager' ),
					/* translators: %s: a number of characters. */
					sprintf( __( 'Use up to %s characters.', 'wpcredits-program-manager' ), number_format_i18n( WPCPM_Countries_Added::LONGEST ) ),
				);
			case 'no-region':
				return array( __( 'The country was not added: it has no region.', 'wpcredits-program-manager' ), __( 'Choose its region.', 'wpcredits-program-manager' ) );
		}

		return array( '', '' );
	}

	/**
	 * What the last press on the countries came to. What was typed in one that was refused goes back into its fields.
	 *
	 * @param string $set The card.
	 * @return array[] None, or one message as `say()` takes it.
	 */
	private static function country_message( $set ) {
		self::$country = array( '', '', '' );

		$left = 'public-forms' === $set ? WPCPM_Flash::take( WPCPM_Settings_Screen::COUNTRY_ADD_ACTION ) : '';

		if ( ! is_array( $left ) || 3 !== count( $left ) ) {
			return array();
		}

		$name    = (string) $left[1];
		$problem = self::country_problem( $left[0] );

		if ( '' !== $problem[0] ) {
			self::$country = array( (string) $left[0], $name, (string) $left[2] );

			return array( array( 'error', $problem[0], self::COUNTRY_FIELD . ( 'no-region' === $left[0] ? '-region' : '' ) ) );
		}

		switch ( $left[0] ) {
			case 'added':
				/* translators: %s: a country. */
				return array( array( 'success', sprintf( __( '%s is on the list. Every form that asks for a country offers it now.', 'wpcredits-program-manager' ), $name ), '' ) );
			case 'removed':
				/* translators: %s: a country. */
				return array( array( 'success', sprintf( __( '%s is off the list. The forms no longer offer it. A record that has it keeps it.', 'wpcredits-program-manager' ), $name ), '' ) );
			case 'listed':
				/* translators: %s: a country, as the forms spell it. */
				return array( array( 'warning', sprintf( __( 'The forms already offer %s, so nothing was changed.', 'wpcredits-program-manager' ), $name ), '' ) );
			case 'failed':
				return array( array( 'error', __( 'The site did not save the change, so the list is as it was. Press the button again.', 'wpcredits-program-manager' ), '' ) );
		}

		return array( array( 'warning', __( 'That country is not among the added ones, so nothing was changed.', 'wpcredits-program-manager' ), '' ) );
	}

	/**
	 * Who is emailed: the five lists, then the days after which the site reminds them, of agreements and of applications.
	 *
	 * @param array $settings Current settings.
	 */
	private static function who_is_emailed( array $settings ) {
		$lists = array(
			'student_interest_notify' => array(
				__( 'Interest from students', 'wpcredits-program-manager' ),
				__( 'A student whose institution is not on the program yet writes to the program.', 'wpcredits-program-manager' ),
			),
			'mentor_notify'           => array(
				__( 'Mentor applications', 'wpcredits-program-manager' ),
				__( 'Somebody applies to mentor.', 'wpcredits-program-manager' ),
			),
			'agreement_notify'        => array(
				__( 'Institutions', 'wpcredits-program-manager' ),
				__( 'An application from a country in nobody\'s area, a signed agreement and its reminders, a change of details, or a last member who left.', 'wpcredits-program-manager' ),
			),
			'report_notify'           => array(
				__( 'Semester reports', 'wpcredits-program-manager' ),
				__( 'The site has drafted a report that waits for review.', 'wpcredits-program-manager' ),
			),
			'sponsor_notify'          => array(
				__( 'Sponsors', 'wpcredits-program-manager' ),
				__( 'A new sponsor application, and any news of a sponsor that has no Administrator of its own.', 'wpcredits-program-manager' ),
			),
		);

		echo '<div class="wpcpm-settings__lists">';

		foreach ( $lists as $name => $list ) {
			self::people( $name, $list[0], $list[1], isset( $settings[ $name ] ) ? (string) $settings[ $name ] : '' );
		}

		echo '</div><div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		self::number(
			'agreement_review_days',
			__( 'Remind about agreements after (days)', 'wpcredits-program-manager' ),
			__( 'From 1 to 60. A reminder goes out every day while a signed agreement waits longer. Institutions and sponsors are told this number of working days.', 'wpcredits-program-manager' ),
			1,
			60,
			(int) $settings['agreement_review_days']
		);
		self::number(
			'application_remind_days',
			__( 'Remind about applications after (days)', 'wpcredits-program-manager' ),
			__( 'From 1 to 60. Monday\'s email names those that waited longer. Each goes to the list of its kind, or only to the institution\'s own Administrator if it has one.', 'wpcredits-program-manager' ),
			1,
			60,
			(int) $settings['application_remind_days']
		);
		echo '</div>';
	}

	/**
	 * Emails to students and mentors: the two the site sends by itself.
	 *
	 * @param array $settings Current settings.
	 */
	private static function student_mentor_emails( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::box(
			'send_welcome_email',
			__( 'Email each new student a link to set a password when their account is made', 'wpcredits-program-manager' ),
			// While the old connection keeps the record, its sync makes the mentors' accounts too, about ninety on
			// a first run, and this box emails them all.
			self::site_keeps_people()
				// A mentor's account is made when the application is approved, and `WPCPM_Mentor_Activation` invites it whatever this says.
				? __( 'While this is off, invite students yourself, under Students. A new mentor gets this email either way, when their application is approved.', 'wpcredits-program-manager' )
				: __( 'It emails each new mentor too. A first sync makes about ninety accounts at once.', 'wpcredits-program-manager' ),
			$settings
		);
		self::box(
			'mentor_assigned_email',
			__( 'Email a mentor when a student is assigned to them', 'wpcredits-program-manager' ),
			__( 'One email lists every student just assigned. It goes out a few minutes later.', 'wpcredits-program-manager' ),
			$settings
		);
		echo '</div>';
	}

	/**
	 * Contact address in emails: the one mailbox the emails name.
	 *
	 * @param array $settings Current settings.
	 */
	private static function mail_contact( array $settings ) {
		self::text(
			'mail_contact',
			__( 'Contact address in emails', 'wpcredits-program-manager' ),
			__( 'A mailbox the Administrators read; left empty, the footer leaves out the sentence that names it.', 'wpcredits-program-manager' ),
			'email',
			(string) $settings['mail_contact']
		);
	}

	/**
	 * Students on the program: the two lists of statuses, each closed, and the rule for a student who leaves.
	 *
	 * @param array $settings Current settings.
	 */
	private static function students_on_program( array $settings ) {
		// Both lists in the form they are kept in, which is the form the boxes post, so a status the list keeps
		// sanitized is found again among the boxes.
		$current = WPCPM_Settings::clean_list( (array) $settings['student_statuses'] );
		$past    = WPCPM_Settings::clean_list( (array) $settings['past_statuses'] );
		$choices = WPCPM_Settings_Choices::status_lists( $settings );
		$why     = WPCPM_Settings_Rows::typed( 'statuses', self::plain( WPCPM_Settings_Choices::why_empty( 'report_statuses', $settings ) ) );

		// The list as this page draws it, one hidden field a status, so the save can tell a list somebody changed
		// from one the page only carried back, and keeps whatever the stored list gains meanwhile, a published
		// track's status above all (BUILDER-3).
		foreach ( (array) $settings['student_statuses'] as $status ) {
			printf( '<input type="hidden" name="%1$s[]" value="%2$s">', esc_attr( WPCPM_Settings::FIELD_DRAWN_STATUSES ), esc_attr( (string) $status ) );
		}

		list( $current_locked, $past_locked ) = self::locked_statuses( $current, $past );

		$words = self::status_words( array_merge( $current, $past, WPCPM_Settings_Rows::choice_values( $choices ) ) );

		echo '<div class="wpcpm-settings__lists">';
		self::ticks(
			'student_statuses',
			__( 'Currently mentoring', 'wpcredits-program-manager' ),
			__( 'A student with one of these statuses is under "Currently mentoring" on their mentor\'s page.', 'wpcredits-program-manager' ),
			$current,
			$choices,
			array(
				'locked' => $current_locked,
				'said'   => $words,
				'add'    => __( 'Add a status', 'wpcredits-program-manager' ),
				'why'    => $why,
			)
		);
		self::ticks(
			'past_statuses',
			__( 'Past students', 'wpcredits-program-manager' ),
			array() === $past_locked
				? __( 'Mentoring has finished. A status ticked in both lists counts as current.', 'wpcredits-program-manager' )
				: __( 'Mentoring has finished. A status ticked in both lists counts as current. The status of a live track cannot be ticked here.', 'wpcredits-program-manager' ),
			$past,
			$choices,
			array(
				'locked' => $past_locked,
				'said'   => $words,
				'add'    => __( 'Add a status', 'wpcredits-program-manager' ),
				'why'    => $why,
			)
		);
		echo '</div>';

		self::answers(
			'student_on_inactive',
			__( 'When a student leaves the program', 'wpcredits-program-manager' ),
			__( 'A graduate keeps the role and the Student Report Card either way. The account is never deleted.', 'wpcredits-program-manager' ),
			array(
				'revoke' => __( 'Remove the Student role, so they lose access to what is for students only', 'wpcredits-program-manager' ),
				'keep'   => __( 'Leave the role in place', 'wpcredits-program-manager' ),
			),
			$settings
		);
	}

	/**
	 * The statuses each list's boxes are locked at, where the save would refuse the change, judged as each refusal
	 * judges it.
	 *
	 * A live track's status that Currently mentoring holds cannot leave it, taken in the form the list keeps it in
	 * (`WPCPM_Settings::tracks_dropped_by()`), and one Past students lacks cannot join it, folded as the track rules
	 * fold it (`WPCPM_Settings::tracks_ended_by()`). Both refusals still hold the save. A Past students box that is
	 * ticked is never locked: taking a status out of it is refused nothing, and the fold cannot see every spelling (a
	 * "<" the list keeps as `&lt;` is not the track's "<"), so a track can stay live beside its status ticked there,
	 * which must still come out.
	 *
	 * @param string[] $current Currently mentoring, as the list keeps it.
	 * @param string[] $past    Past students, as the list keeps it.
	 * @return array{0: array<string, string>, 1: array<string, string>} Status => why its box is locked, for each list;
	 *               '' where the list's own hint says it.
	 */
	private static function locked_statuses( array $current, array $past ) {
		$current_locked = array();
		$past_locked    = array();

		foreach ( WPCPM_Settings_Choices::tracks_statuses() as $status => $track ) {
			$listed = WPCPM_Settings::clean_list( array( $status ) );

			if ( array() === $listed ) {
				continue;
			}

			$listed = $listed[0];
			$ended  = class_exists( 'WPCPM_Track_Definition' ) ? WPCPM_Track_Definition::is_refused_status( (string) $status, $past ) : in_array( $listed, $past, true );

			if ( in_array( $listed, $current, true ) ) {
				/* translators: %s: a track's name. */
				$current_locked[ $listed ] = sprintf( __( 'Kept while %s is live in the Track Builder.', 'wpcredits-program-manager' ), $track );
			}

			if ( ! $ended && ! in_array( $listed, $past, true ) ) {
				$past_locked[ $listed ] = '';
			}
		}

		return array( $current_locked, $past_locked );
	}

	/**
	 * What each status is called where people read it, for the ones shown in other words (`WPCPM_Program::status_words()`).
	 * A track's status is left out: its box in Currently mentoring names the track already.
	 *
	 * @param string[] $statuses The statuses.
	 * @return array<string, string> Status => the line under its box.
	 */
	private static function status_words( array $statuses ) {
		$tracks = array_flip( WPCPM_Settings::clean_list( array_keys( WPCPM_Settings_Choices::tracks_statuses() ) ) );
		$said   = array();

		foreach ( class_exists( 'WPCPM_Program' ) ? array_unique( $statuses ) : array() as $status ) {
			$words = WPCPM_Program::status_words( $status );

			if ( $words !== $status && ! isset( $tracks[ $status ] ) ) {
				/* translators: %s: a status, in the words people read it by. */
				$said[ $status ] = sprintf( __( 'Shown as "%s".', 'wpcredits-program-manager' ), $words );
			}
		}

		return $said;
	}

	/**
	 * Student Report Card: where a student lands, and the card for new students.
	 *
	 * @param array $settings Current settings.
	 */
	private static function student_report_card( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::landing(
			'student_home',
			__( 'Open the Student Report Card when a student logs in', 'wpcredits-program-manager' ),
			__( 'A student who followed a link to another page still gets that page.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Students_Dashboard' ) ? (string) WPCPM_Students_Dashboard::page_url() : '',
			__( 'Student Report Card', 'wpcredits-program-manager' ),
			$settings
		);
		self::box(
			'student_checklist_enabled',
			__( 'Show new students the "Your first weeks" card', 'wpcredits-program-manager' ),
			__( 'A list of first things to do. Students who started in the four weeks before you turn it on see it, and everybody who starts later.', 'wpcredits-program-manager' ),
			$settings
		);
		echo '</div>';
	}

	/**
	 * The daily list's three answers.
	 *
	 * @return array<string, array{label: string, hint: string}>
	 */
	private static function quiet_modes() {
		return array(
			'off'     => array(
				'label' => __( 'Off', 'wpcredits-program-manager' ),
				'hint'  => __( 'The site keeps no list.', 'wpcredits-program-manager' ),
			),
			'preview' => array(
				'label' => __( 'Preview', 'wpcredits-program-manager' ),
				'hint'  => __( 'Administrators see the list on the page Students gone quiet. Nobody is emailed.', 'wpcredits-program-manager' ),
			),
			'on'      => array(
				'label' => __( 'On', 'wpcredits-program-manager' ),
				'hint'  => __( 'The student gets a reminder, their mentor an email that day, and the Administrators a list every Monday.', 'wpcredits-program-manager' ),
			),
		);
	}

	/**
	 * Quiet students: the daily list's switch, and the days.
	 *
	 * @param array $settings Current settings.
	 */
	private static function quiet_students( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::answers(
			'student_flags_mode',
			__( 'Daily list', 'wpcredits-program-manager' ),
			'',
			self::quiet_modes(),
			$settings
		);
		self::number(
			'student_quiet_days',
			__( 'Days of quiet', 'wpcredits-program-manager' ),
			__( 'From 7 to 60. A student with a call booked is never quiet.', 'wpcredits-program-manager' ),
			7,
			60,
			isset( $settings['student_quiet_days'] ) ? (int) $settings['student_quiet_days'] : 14
		);
		echo '</div>';
	}

	/**
	 * Mentor applications: what a selected applicant is sent, when they become a mentor, when they lapse, and whether they
	 * are reminded of the course before that.
	 *
	 * @param array $settings Current settings.
	 */
	private static function mentor_applications( array $settings ) {
		self::box(
			'mentor_activation_enabled',
			__( 'Make mentors from applications', 'wpcredits-program-manager' ),
			__( 'An approved applicant who completed the course can be made a mentor. While this is off, nobody can do it, not even the daily check, whatever its own box says.', 'wpcredits-program-manager' ),
			$settings
		);
		echo '<div class="wpcpm-settings__columns">';
		self::text(
			'mentor_course_link',
			__( 'Mentors\' course invitation link', 'wpcredits-program-manager' ),
			__( 'The email to an approved applicant gives this link. While it is empty, nobody can be approved. It must start with https://.', 'wpcredits-program-manager' ),
			'url',
			isset( $settings['mentor_course_link'] ) ? (string) $settings['mentor_course_link'] : ''
		);
		self::number(
			'mentor_lapse_days',
			__( 'Days before an approved application closes', 'wpcredits-program-manager' ),
			__( 'From 14 to 365. An applicant who has not completed the course by then moves to Closed, and can be approved again. Never before the day an email gave them.', 'wpcredits-program-manager' ),
			14,
			365,
			isset( $settings['mentor_lapse_days'] ) ? (int) $settings['mentor_lapse_days'] : 90
		);
		echo '</div><div class="wpcpm-settings__form">';
		self::box(
			'mentor_course_reminders',
			__( 'Email a reminder to approved applicants who have not completed the course', 'wpcredits-program-manager' ),
			__( 'Two emails at most: one after 14 of the days set above, and one when 14 are left. If fewer than 42 are set, only the second. At most 20 go out in a day.', 'wpcredits-program-manager' ),
			$settings
		);

		if ( class_exists( 'WPCPM_Mentor_Reminders' ) ) {
			printf( '<p class="wpcpm-settings__page">%s</p>', esc_html( WPCPM_Mentor_Reminders::sentence() ) );
		}

		echo '</div>';
	}

	/**
	 * Mentors on the program: where a mentor lands, whether they are asked for their hours, the students each one takes,
	 * and the rule for one who stops.
	 *
	 * @param array $settings Current settings.
	 */
	private static function mentors_on_program( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::landing(
			'mentor_home',
			__( 'Open the Mentor Report Card when a mentor logs in', 'wpcredits-program-manager' ),
			__( 'A mentor who followed a link to another page still gets that page. Administrators are not affected.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Mentors_Dashboard' ) ? (string) WPCPM_Mentors_Dashboard::page_url() : '',
			__( 'Mentor Report Card', 'wpcredits-program-manager' ),
			$settings
		);
		self::box(
			'mentor_hours_ask',
			__( 'Ask mentors how many hours they gave', 'wpcredits-program-manager' ),
			__( 'Once a month, on their Mentor Report Card. Nobody is emailed. Turn it on only when the Privacy Notice says so. When it is off, the hours already given stay.', 'wpcredits-program-manager' ),
			$settings
		);
		self::number(
			'students_per_mentor',
			__( 'Students per mentor', 'wpcredits-program-manager' ),
			__( 'From 1 to 20. The cohort timeline counts this many places for a mentor who has not said how many students they can take. You can still assign more.', 'wpcredits-program-manager' ),
			1,
			20,
			isset( $settings['students_per_mentor'] ) ? (int) $settings['students_per_mentor'] : 3
		);
		self::answers(
			'on_inactive',
			__( 'When a mentor is no longer active', 'wpcredits-program-manager' ),
			__( 'Their list of students is cleared either way. The account is never deleted.', 'wpcredits-program-manager' ),
			array(
				'revoke' => __( 'Remove the Mentor role', 'wpcredits-program-manager' ),
				'keep'   => __( 'Leave the role in place', 'wpcredits-program-manager' ),
			),
			$settings
		);
		echo '</div>';
	}

	/**
	 * Institution accounts: what an institution's people can do, where they land, and the rule for one that leaves.
	 *
	 * @param array $settings Current settings.
	 */
	private static function school_accounts( array $settings ) {
		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		self::box(
			'import_enabled',
			__( 'Let an institution enroll its students', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Institution_Import' )
				? sprintf(
					/* translators: %s: how many students a day. */
					__( 'It adds Enroll students to the Institution Dashboard, for one student or a list. An institution can enroll %s students a day.', 'wpcredits-program-manager' ),
					number_format_i18n( WPCPM_Institution_Import::ROWS_PER_DAY )
				)
				: __( 'It adds Enroll students to the Institution Dashboard, for one student or a list.', 'wpcredits-program-manager' ),
			$settings
		);
		self::box(
			'institution_provision',
			__( 'Make the first account of a Confirmed institution automatically', 'wpcredits-program-manager' ),
			__( 'From the institution\'s contact email, once its agreement is recorded. While this is off, press Create account under Accounts.', 'wpcredits-program-manager' ),
			$settings
		);
		self::landing(
			'institution_home',
			__( 'Open the Institution Dashboard when an institution\'s person logs in', 'wpcredits-program-manager' ),
			__( 'A person who followed a link to another page still gets that page.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Institutions_Dashboard' ) ? (string) WPCPM_Institutions_Dashboard::page_url() : '',
			__( 'Institution Dashboard', 'wpcredits-program-manager' ),
			$settings
		);
		self::answers(
			'institution_on_inactive',
			__( 'When an institution\'s stage says it has left the program', 'wpcredits-program-manager' ),
			__( 'Either way its agreement no longer counts as recorded. The accounts are never deleted.', 'wpcredits-program-manager' ),
			array(
				'revoke' => __( 'Remove its people, so they lose access to its students', 'wpcredits-program-manager' ),
				'keep'   => __( 'Leave its people in place; they see only the Overview and the Agreement', 'wpcredits-program-manager' ),
			),
			$settings
		);
		echo '</div>';
	}

	/**
	 * Agreements and reports: where the agreement's wording is, and the reports' drafting.
	 *
	 * @param array $settings Current settings.
	 */
	private static function agreements_reports( array $settings ) {
		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		self::text(
			'agreement_doc_url',
			__( 'The agreement\'s wording', 'wpcredits-program-manager' ),
			__( 'The Google Doc the site\'s copy of the Collaboration Agreement came from. Google addresses only.', 'wpcredits-program-manager' ),
			'url',
			(string) $settings['agreement_doc_url'],
			__( 'https://docs.google.com/document/d/...', 'wpcredits-program-manager' )
		);
		self::box(
			'report_autodraft',
			__( 'Draft each institution\'s semester report when the semester ends', 'wpcredits-program-manager' ),
			__( 'While this is off, a report is drafted only when an Administrator presses Draft now.', 'wpcredits-program-manager' ),
			$settings
		);
		self::number(
			'report_autodraft_grace_days',
			__( 'Days to wait for the last students', 'wpcredits-program-manager' ),
			__( 'From 7 to 365. When a semester ends, the report waits this long for students still in progress. Then it is drafted, and says how many there were.', 'wpcredits-program-manager' ),
			7,
			365,
			(int) $settings['report_autodraft_grace_days']
		);
		echo '</div>';
	}

	/**
	 * Sponsors' accounts and offers: where a sponsor's people land, the rule for one that stops, and two limits.
	 *
	 * @param array $settings Current settings.
	 */
	private static function sponsor_accounts( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::landing(
			'sponsor_home',
			__( 'Open the Sponsor Dashboard when a sponsor\'s person logs in', 'wpcredits-program-manager' ),
			__( 'Mentors and Administrators are not affected.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Sponsors_Dashboard' ) ? (string) WPCPM_Sponsors_Dashboard::page_url() : '',
			__( 'Sponsor Dashboard', 'wpcredits-program-manager' ),
			$settings
		);
		self::answers(
			'sponsor_on_inactive',
			__( 'When a sponsor is no longer Approved', 'wpcredits-program-manager' ),
			__( 'Nothing is deleted. A pause is often short.', 'wpcredits-program-manager' ),
			array(
				'revoke' => __( 'Remove its accounts, so they lose access to its Sponsor Dashboard', 'wpcredits-program-manager' ),
				'keep'   => __( 'Leave their access in place', 'wpcredits-program-manager' ),
			),
			$settings
		);
		echo '<div class="wpcpm-settings__stack">';
		self::number(
			'logo_max_kb',
			__( 'Largest logo, in KB', 'wpcredits-program-manager' ),
			__( 'From 100 to 8192. Also for logos sent with an application.', 'wpcredits-program-manager' ),
			100,
			8192,
			isset( $settings['logo_max_kb'] ) ? (int) $settings['logo_max_kb'] : 1024
		);
		self::number(
			'offer_low_stock',
			__( 'Warn when fewer codes than this are left', 'wpcredits-program-manager' ),
			__( 'From 1 to 1000. The sponsor and its Administrator are emailed once. Each offer can have its own number.', 'wpcredits-program-manager' ),
			1,
			1000,
			isset( $settings['offer_low_stock'] ) ? (int) $settings['offer_low_stock'] : 10
		);
		echo '</div></div>';
	}

	/**
	 * Tools from our sponsors: the two places the section stands.
	 *
	 * @param array $settings Current settings.
	 */
	private static function sponsor_tools( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::box(
			'tools_students',
			__( 'Show them on the Student Report Card', 'wpcredits-program-manager' ),
			__( 'A student sees the offers open to students.', 'wpcredits-program-manager' ),
			$settings
		);
		self::box(
			'tools_mentors',
			__( 'Show them on the Mentor Report Card', 'wpcredits-program-manager' ),
			__( 'A mentor sees the offers a sponsor opened to mentors.', 'wpcredits-program-manager' ),
			$settings
		);
		echo '</div>';
	}

	/**
	 * Sponsor tiers: the switch, and the day the tiers count from.
	 *
	 * @param array $settings Current settings.
	 */
	private static function sponsor_tiers( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		self::box(
			'sponsor_tiers_live',
			__( 'Use the sponsor tiers', 'wpcredits-program-manager' ),
			__( 'Turning this off hides the Partners page, the Sponsors block, the badges, the sponsors\' events and each sponsor\'s "Your sponsorship" page. Nothing is deleted.', 'wpcredits-program-manager' ),
			$settings
		);
		self::text(
			'sponsor_tier_grace_until',
			__( 'Tier grace date', 'wpcredits-program-manager' ),
			__( 'Until this day ends, every post from a sponsor stays on the site. After it, a sponsor with too many posts for its tier has the newest ones hidden, not deleted.', 'wpcredits-program-manager' ),
			'date',
			(string) $settings['sponsor_tier_grace_until']
		);
		echo '</div>';
	}

	/**
	 * Whether the box that publishes the Partners page would do it now: the tiers are in use, and it is not public yet.
	 *
	 * @param array $settings Current settings.
	 * @return bool
	 */
	private static function can_publish( array $settings ) {
		return class_exists( 'WPCPM_Sponsors_Page' ) && ! empty( $settings['sponsor_tiers_live'] ) && 'publish' !== WPCPM_Sponsors_Page::status() && ! WPCPM_Sponsors_Page::is_limited();
	}

	/**
	 * The Partners page: who can read it now, a link to it, and the box that makes it public while it is not. The box is the
	 * one way the plugin publishes it. While the tiers are off nothing can, so there is no box, only what it waits for.
	 *
	 * @param array $settings Current settings.
	 */
	private static function partners_page( array $settings ) {
		if ( ! class_exists( 'WPCPM_Sponsors_Page' ) ) {
			return;
		}

		$status = WPCPM_Sponsors_Page::status();
		$live   = ! empty( $settings['sponsor_tiers_live'] );
		$public = $live && WPCPM_Sponsors_Page::is_public();
		// Published or not, what the page itself is set to keeps visitors out.
		$limited = $live && WPCPM_Sponsors_Page::is_limited();
		$states  = array(
			''        => __( 'There is no Partners page yet. The site makes it when you publish it.', 'wpcredits-program-manager' ),
			'publish' => $public ? __( 'Visitors can read it.', 'wpcredits-program-manager' ) : __( 'Visitors cannot read it.', 'wpcredits-program-manager' ),
			'draft'   => __( 'Visitors cannot read it. It is a draft.', 'wpcredits-program-manager' ),
			'pending' => __( 'Visitors cannot read it. It is waiting for review.', 'wpcredits-program-manager' ),
			'private' => __( 'Visitors cannot read it. It is private.', 'wpcredits-program-manager' ),
			'future'  => __( 'Visitors cannot read it yet. It is scheduled, and becomes public on the day it is set to.', 'wpcredits-program-manager' ),
		);
		$tag     = $public ? WPCPM_UI::tag( __( 'Public', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Not public', 'wpcredits-program-manager' ) );
		$says    = isset( $states[ $status ] ) ? $states[ $status ] : __( 'Visitors cannot read it.', 'wpcredits-program-manager' );
		// That card is closed: the link opens it.
		$tiers  = '<a href="' . esc_url( WPCPM_Settings_View::card_url( 'sponsor-tiers' ) ) . '">' . esc_html( self::titles()['sponsor-tiers'] ) . '</a>';
		$editor = '<a href="' . esc_url( admin_url( 'post.php?post=' . WPCPM_Sponsors_Page::page_id() . '&action=edit' ) ) . '">' . esc_html__( 'WordPress editor', 'wpcredits-program-manager' ) . '</a>';

		if ( $limited ) {
			$says = 'publish' === $status
				? __( 'It is published, but not everybody can read it: it has a password, or its Program access is limited.', 'wpcredits-program-manager' )
				: __( 'Visitors cannot read it, and could not if it were published: it has a password, or its Program access is limited.', 'wpcredits-program-manager' );
		}

		echo WPCPM_UI::intro( '', '', '', $tag . ' ' . esc_html( $says ), 'wpcpm-settings__state' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_UI.

		if ( $public ) {
			self::page_line( WPCPM_Sponsors_Page::page_url(), '', __( 'Partners page', 'wpcredits-program-manager' ) );

			/* translators: 1: a link with the words WordPress editor, 2: a link with the name of the card Sponsor tiers. */
			$hide = sprintf( esc_html__( 'To hide it, set it to Draft in the %1$s, or turn off "Use the sponsor tiers" under %2$s, which hides the rest of the tiers too. The sponsor application then does not ask for a level.', 'wpcredits-program-manager' ), $editor, $tiers );

			echo WPCPM_UI::intro( '', 'muted', '', $hide ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

			return;
		}

		// Nothing to publish: what keeps visitors out is set on the page, in the editor.
		if ( $limited ) {
			$open = 'publish' === $status
				/* translators: %s: a link with the words WordPress editor. */
				? sprintf( esc_html__( 'Change that in the %s. Until then the sponsor application does not ask for a level.', 'wpcredits-program-manager' ), $editor )
				/* translators: %s: a link with the words WordPress editor. */
				: sprintf( esc_html__( 'Change that in the %s, then publish the page here.', 'wpcredits-program-manager' ), $editor );

			echo WPCPM_UI::intro( '', 'muted', '', $open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

			return;
		}

		if ( '' !== $status ) {
			printf(
				'<p class="wpcpm-settings__page"><a href="%1$s">%2$s</a></p>',
				esc_url( (string) get_preview_post_link( WPCPM_Sponsors_Page::page_id() ) ),
				$live ? esc_html__( 'Look at it before you publish it', 'wpcredits-program-manager' ) : esc_html__( 'Look at it', 'wpcredits-program-manager' )
			);
		}

		if ( ! $live ) {
			/* translators: %s: a link with the name of the card Sponsor tiers. */
			$waits = sprintf( esc_html__( 'It can be public only while "Use the sponsor tiers" is ticked, under %s.', 'wpcredits-program-manager' ), $tiers );

			echo WPCPM_UI::intro( '', 'muted', '', $waits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

			return;
		}

		self::box(
			WPCPM_Settings_Screen::PUBLISH_PARTNERS,
			__( 'Publish the Partners page now', 'wpcredits-program-manager' ),
			__( 'When you save, anybody can read it, and the sponsor application asks for a level and shows what each includes. No other Save publishes it.', 'wpcredits-program-manager' ),
			array()
		);
	}

	/**
	 * What the last Save did to the Partners page, said on the card whose Save did it: the tiers' switch turned off takes a
	 * public page back, and everything else is the page's own card.
	 *
	 * @param string $set The card being drawn.
	 * @return array[] None, or one message: its tone, its words, and the ID of the control it is about.
	 */
	private static function partners_message( $set ) {
		$became = (string) WPCPM_Flash::peek( WPCPM_Settings_Screen::PUBLISH_PARTNERS );

		if ( ( 'withdrawn' === $became ? 'sponsor-tiers' : 'partners-page' ) !== $set ) {
			return array();
		}

		WPCPM_Flash::take( WPCPM_Settings_Screen::PUBLISH_PARTNERS );

		$box = isset( self::$drawn[ WPCPM_Settings_Screen::PUBLISH_PARTNERS ] ) ? self::$drawn[ WPCPM_Settings_Screen::PUBLISH_PARTNERS ]['id'] : '';

		switch ( $became ) {
			case 'published':
				return array( array( 'success', __( 'The Partners page is public now.', 'wpcredits-program-manager' ), '' ) );
			case 'not-ticked':
				return array( array( 'info', __( 'Nothing changed: the box was not ticked, so the Partners page stays as it is.', 'wpcredits-program-manager' ), $box ) );
			case 'withdrawn':
				return array( array( 'info', __( 'The Partners page is a draft again, so visitors cannot read it.', 'wpcredits-program-manager' ), '' ) );
			case 'tiers-off':
				return array( array( 'warning', __( 'The Partners page was not made public: it can be public only while "Use the sponsor tiers" is ticked.', 'wpcredits-program-manager' ), '' ) );
			case 'limited':
				return array( array( 'warning', __( 'The Partners page was not made public: it has a password, or its Program access is limited, so visitors could not read it.', 'wpcredits-program-manager' ), '' ) );
			case 'failed':
				return array( array( 'error', __( 'The Partners page could not be made public. Save again, or publish it in the WordPress editor, under Pages.', 'wpcredits-program-manager' ), $box ) );
		}

		return array();
	}

	/* ---- The controls, each noting what a message about it needs. `WPCPM_Help_Settings` and the checker's cards draw theirs with them too. ---- */

	/**
	 * A setting's control ID, noted with its name for the card's messages.
	 *
	 * @param string $name  The setting.
	 * @param string $label Its name on the card.
	 * @param string $id    The control's ID, when a message leads to another control than the setting's own.
	 * @return string The ID.
	 */
	public static function control( $name, $label, $id = '' ) {
		$own = 'wpcpm-setting-' . $name;

		self::$drawn[ $name ] = array(
			'id'    => '' !== $id ? $id : $own,
			'label' => $label,
		);

		return $own;
	}

	/**
	 * What the last Save refused for a setting.
	 *
	 * @param string $name The setting.
	 * @return string The sentence, or ''.
	 */
	public static function problem( $name ) {
		return isset( self::$kept['problems'][ $name ] ) && is_string( self::$kept['problems'][ $name ] ) ? self::$kept['problems'][ $name ] : '';
	}

	/**
	 * What was typed for a setting the last Save refused.
	 *
	 * @param string $name The setting.
	 * @return mixed Null when it was not refused.
	 */
	public static function typed( $name ) {
		return isset( self::$kept['values'][ $name ] ) ? self::$kept['values'][ $name ] : null;
	}

	/**
	 * A setting that is on or off: one box that is its own question.
	 *
	 * @param string $name     The setting.
	 * @param string $label    What is true while it is ticked.
	 * @param string $hint     What it does, in a sentence.
	 * @param array  $settings Current settings.
	 */
	public static function box( $name, $label, $hint, array $settings ) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices().
		echo WPCPM_UI::choices(
			array(
				'id'      => self::control( $name, $label ),
				'name'    => $name,
				'options' => array(
					'1' => array(
						'label' => $label,
						'hint'  => $hint,
					),
				),
				'checked' => ! empty( $settings[ $name ] ) ? array( '1' ) : array(),
				'problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A landing page's box, with the page's address under it, or the sentence that it is missing.
	 *
	 * @param string $name     The setting.
	 * @param string $label    What is true while it is ticked.
	 * @param string $hint     The exceptions, in a sentence.
	 * @param string $url      The page's address, or ''.
	 * @param string $page     The page's name.
	 * @param array  $settings Current settings.
	 */
	private static function landing( $name, $label, $hint, $url, $page, array $settings ) {
		echo '<div class="wpcpm-settings__form">';
		self::box( $name, $label, $hint, $settings );
		self::page_line( $url, __( 'Its page is missing: re-activate the plugin to recreate it.', 'wpcredits-program-manager' ), $page );
		echo '</div>';
	}

	/**
	 * The line under a box that is about a page: a link to it, or what to do while there is none.
	 *
	 * @param string $url     The page's address, or ''.
	 * @param string $missing What to say with no page.
	 * @param string $about   What the page is, for somebody who hears the link alone.
	 */
	private static function page_line( $url, $missing, $about ) {
		if ( '' === $url ) {
			printf( '<p class="wpcpm-settings__page wpcpm-settings__page--missing">%s</p>', esc_html( $missing ) );

			return;
		}

		printf(
			'<p class="wpcpm-settings__page"><a href="%1$s">%2$s<span class="screen-reader-text">: %3$s</span></a></p>',
			esc_url( $url ),
			esc_html__( 'See the page', 'wpcredits-program-manager' ),
			esc_html( $about )
		);
	}

	/**
	 * A setting with a few answers, all of them in view.
	 *
	 * @param string $name     The setting.
	 * @param string $label    The question.
	 * @param string $hint     What is true whatever the answer, or ''.
	 * @param array  $answers  Value => its words, or its words and a hint (`WPCPM_UI::choices()`).
	 * @param array  $settings Current settings.
	 */
	public static function answers( $name, $label, $hint, array $answers, array $settings ) {
		$stored = isset( $settings[ $name ] ) ? (string) $settings[ $name ] : '';

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices().
		echo WPCPM_UI::choices(
			array(
				'id'            => self::control( $name, $label, WPCPM_UI::choice_id( 'wpcpm-setting-' . $name, $stored ) ),
				'legend'        => $label,
				'name'          => $name,
				'type'          => 'radio',
				'options'       => $answers,
				'checked'       => $stored,
				'hint'          => $hint,
				'group_problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A setting that is a whole number between two others.
	 *
	 * @param string $name  The setting.
	 * @param string $label Its name.
	 * @param string $hint  What it does.
	 * @param int    $min   The lowest the save keeps.
	 * @param int    $max   The highest.
	 * @param int    $value The number stored.
	 */
	public static function number( $name, $label, $hint, $min, $max, $value ) {
		$typed = self::typed( $name );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		echo WPCPM_UI::field(
			array(
				'type'    => 'number',
				'id'      => self::control( $name, $label ),
				'name'    => $name,
				'label'   => $label,
				'value'   => is_string( $typed ) ? $typed : (string) $value,
				'hint'    => $hint,
				'attrs'   => array(
					'min'  => $min,
					'max'  => $max,
					'step' => 1,
				),
				'problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A setting that is a line of text, a link or a date.
	 *
	 * @param string $name        The setting.
	 * @param string $label       Its name.
	 * @param string $hint        What it does.
	 * @param string $type        The box's type.
	 * @param string $value       What is stored.
	 * @param string $placeholder The shape of an answer, or ''.
	 */
	public static function text( $name, $label, $hint, $type, $value, $placeholder = '' ) {
		$typed = self::typed( $name );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		echo WPCPM_UI::field(
			array(
				'type'    => $type,
				'id'      => self::control( $name, $label ),
				'name'    => $name,
				'label'   => $label,
				'value'   => is_string( $typed ) ? $typed : $value,
				'hint'    => $hint,
				'attrs'   => array( 'placeholder' => $placeholder ),
				'problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A setting that is several lines of text.
	 *
	 * @param string $name        The setting.
	 * @param string $label       Its name.
	 * @param string $hint        What it does.
	 * @param string $value       What is stored.
	 * @param string $placeholder What counts while it is empty, or ''.
	 * @param int    $rows        How many lines the box shows.
	 */
	public static function area( $name, $label, $hint, $value, $placeholder = '', $rows = 4 ) {
		$typed = self::typed( $name );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		echo WPCPM_UI::field(
			array(
				'type'    => 'textarea',
				'id'      => self::control( $name, $label ),
				'name'    => $name,
				'label'   => $label,
				'value'   => is_string( $typed ) ? $typed : $value,
				'rows'    => (int) $rows,
				'hint'    => $hint,
				'attrs'   => array( 'placeholder' => $placeholder ),
				'problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A setting that is one of a list too long to show whole.
	 *
	 * @param string $name    The setting.
	 * @param string $label   Its name.
	 * @param string $hint    What it does.
	 * @param array  $options Value => its words, the one stored among them.
	 * @param string $value   What is stored.
	 */
	public static function pick( $name, $label, $hint, array $options, $value ) {
		$typed = self::typed( $name );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		echo WPCPM_UI::field(
			array(
				'type'    => 'select',
				'id'      => self::control( $name, $label ),
				'name'    => $name,
				'label'   => $label,
				'value'   => is_string( $typed ) ? $typed : $value,
				'options' => $options,
				'hint'    => $hint,
				'problem' => self::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A setting that is a list to tick, with a line to add an entry of one's own when the list takes one.
	 *
	 * The list is long, so it is closed, and its head names what is stored: a tick the last Save refused is in the boxes
	 * alone, so it does not look saved. The list opens by itself when that Save has something to say about it.
	 *
	 * An empty value goes first, so a list with every box cleared is still a post. With no list to tick, the entries
	 * are typed one a line, as the save has always read them.
	 *
	 * @param string   $name    The setting.
	 * @param string   $label   Its name.
	 * @param string   $hint    What a tick means.
	 * @param string[] $ticked  The entries stored.
	 * @param array    $choices Value => words, or groups of them.
	 * @param array    $more    `locked` (value => why, or '' where the hint says it), `said` (value => the line under its
	 *                          box, when it is not locked with one), `add` (the line's label), `why` (what to say beside
	 *                          the typed list).
	 */
	private static function ticks( $name, $label, $hint, array $ticked, array $choices, array $more = array() ) {
		$stored = WPCPM_Settings::clean_list( $ticked );
		$typed  = self::typed( $name );
		$ticked = is_array( $typed ) ? WPCPM_Settings::clean_list( $typed ) : $stored;

		if ( array() === $choices ) {
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
			echo WPCPM_UI::field(
				array(
					'type'    => 'textarea',
					'id'      => self::control( $name, $label ),
					'name'    => $name,
					'label'   => $label,
					'value'   => is_string( $typed ) ? $typed : implode( "\n", $ticked ),
					'hint'    => $hint,
					'problem' => self::problem( $name ),
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo WPCPM_UI::intro( isset( $more['why'] ) ? (string) $more['why'] : '', 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		$locked  = isset( $more['locked'] ) && is_array( $more['locked'] ) ? $more['locked'] : array();
		$notes   = isset( $more['said'] ) && is_array( $more['said'] ) ? $more['said'] : array();
		$entries = array();
		$options = array();

		foreach ( $choices as $value => $words ) {
			$entries += is_array( $words ) ? $words : array( $value => $words );
		}

		// An entry stored that no list holds still has its box, so a Save cannot lose it unseen.
		foreach ( $entries + array_combine( $ticked, $ticked ) + array_combine( $stored, $stored ) as $entry => $words ) {
			$why = isset( $locked[ $entry ] ) ? (string) $locked[ $entry ] : '';

			$options[ (string) $entry ] = array(
				'label'  => (string) $words,
				'hint'   => '' === $why && isset( $notes[ $entry ] ) ? (string) $notes[ $entry ] : $why,
				'locked' => isset( $locked[ $entry ] ),
			);
		}

		$id = self::control( $name, $label, WPCPM_UI::choice_id( 'wpcpm-setting-' . $name, (string) array_key_first( $options ) ) );

		$named = array_map(
			static function ( $entry ) use ( $options ) {
				return $options[ (string) $entry ]['label'];
			},
			$stored
		);

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::inner_open(
			array(
				'title'  => $label,
				'second' => array() === $named ? __( 'None ticked', 'wpcredits-program-manager' ) : implode( ', ', $named ),
				'open'   => in_array( $name, self::$noted, true ),
			)
		);
		echo '<div class="wpcpm-settings__list">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="">';
		echo WPCPM_UI::choices(
			array(
				'id'            => $id,
				'legend'        => $label,
				'name'          => $name . '[]',
				'options'       => $options,
				'checked'       => $ticked,
				'hint'          => $hint,
				'group_problem' => self::problem( $name ),
				'columns'       => true,
			)
		);

		if ( isset( $more['add'] ) ) {
			echo WPCPM_UI::field(
				array(
					'id'    => $id . '-add',
					'name'  => $name . '[]',
					'label' => (string) $more['add'],
					'value' => '',
					'hint'  => __( 'Type it as it should read, then save. It joins the list, ticked.', 'wpcredits-program-manager' ),
				)
			);
		}
		echo '</div>';
		echo WPCPM_UI::inner_close();
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * One list of who is emailed: every Administrator, or the people named, the Administrators as boxes and anybody
	 * else as addresses.
	 *
	 * Each list is closed, and its head says who is emailed now: five of them open are two screens of boxes. What the last
	 * Save refused is in the boxes and the line alone, never in the head, where it would look saved. The list opens by
	 * itself when that Save has something to say about it.
	 *
	 * @param string $name  The setting: a key of `WPCPM_Settings::NOTIFY_LISTS`.
	 * @param string $label What the emails are about.
	 * @param string $hint  When one is sent.
	 * @param string $value The addresses stored, separated by commas; '' for every Administrator.
	 */
	private static function people( $name, $label, $hint, $value ) {
		$typed    = self::typed( $name );
		$everyone = '' === trim( $value );
		$stored   = self::addressees( array( $value ) );
		$parts    = null === $typed ? $stored : self::addressees( (array) $typed );
		$id       = self::control( $name, $label, 'wpcpm-setting-' . $name . '-other' );
		$problem  = self::problem( $name );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::inner_open(
			array(
				'title'  => $label,
				'second' => $everyone ? __( 'Every Administrator', 'wpcredits-program-manager' ) : implode( ', ', array_merge( $stored['names'], $stored['others'] ) ),
				'open'   => in_array( $name, self::$noted, true ),
			)
		);
		printf( '<fieldset class="wpcpm-ui-choices wpcpm-ui-choices--set wpcpm-settings__people" aria-describedby="%1$s"><legend class="screen-reader-text">%2$s</legend>', esc_attr( $id . '-hint' ), esc_html( $label ) );
		echo WPCPM_UI::intro( $hint, 'muted', $id . '-hint' );
		echo WPCPM_UI::choices(
			array(
				'id'      => $id . '-everyone',
				'name'    => $name . WPCPM_Settings::EVERYONE_SUFFIX,
				'options' => array(
					'1' => array(
						'label' => __( 'Every Administrator', 'wpcredits-program-manager' ),
						'hint'  => __( 'While this is ticked, the names and addresses under it are not used.', 'wpcredits-program-manager' ),
					),
				),
				'checked' => $everyone && null === $typed ? array( '1' ) : array(),
			)
		);

		if ( array() !== $parts['choices'] ) {
			echo WPCPM_UI::choices(
				array(
					'id'      => $id,
					'legend'  => __( 'Administrators', 'wpcredits-program-manager' ),
					'name'    => $name . '[]',
					'options' => $parts['choices'],
					'checked' => $parts['ticked'],
					'columns' => true,
				)
			);
		}

		echo WPCPM_UI::field(
			array(
				'id'      => $id . '-other',
				'name'    => $name . '[]',
				'label'   => __( 'Other addresses', 'wpcredits-program-manager' ),
				'value'   => implode( ', ', $parts['others'] ),
				'hint'    => __( 'Separate addresses with a comma.', 'wpcredits-program-manager' ),
				'attrs'   => array(
					'placeholder'  => __( 'one@example.org, two@example.org', 'wpcredits-program-manager' ),
					'autocomplete' => 'off',
				),
				'problem' => $problem,
			)
		);
		echo '</fieldset>';
		echo WPCPM_UI::inner_close();
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The people of a list, told apart: the ones who are Administrators now, and every other address.
	 *
	 * An address no Administrator has, one of somebody with another role included, stands among the others, so what is
	 * stored is always in view and a Save that changes nothing keeps it.
	 *
	 * @param array $entries The addresses, each entry holding one or several.
	 * @return array{choices: array<string, array{label: string, address: string}>, ticked: string[], names: string[], others: string[]}
	 *               `names` are the ticked Administrators' own.
	 */
	private static function addressees( array $entries ) {
		$choices = array();
		$known   = array();
		$people  = array();
		$ticked  = array();
		$others  = array();

		foreach ( WPCPM_Settings_Choices::managers() as $group ) {
			foreach ( $group as $email => $person ) {
				$email = (string) $email;

				$choices[ $email ] = array(
					'label'   => (string) $person,
					'address' => $email,
				);

				$known[ strtolower( $email ) ] = $email;
				$people[ $email ]              = (string) $person;
			}
		}

		foreach ( array_filter( $entries, 'is_string' ) as $entry ) {
			foreach ( preg_split( '/[\s,]+/', $entry, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
				if ( isset( $known[ strtolower( $address ) ] ) ) {
					$ticked[] = $known[ strtolower( $address ) ];
				} else {
					$others[] = $address;
				}
			}
		}

		$ticked = array_values( array_unique( $ticked ) );

		return array(
			'choices' => $choices,
			'ticked'  => $ticked,
			'names'   => array_values( array_intersect_key( $people, array_flip( $ticked ) ) ),
			'others'  => array_values( array_unique( $others ) ),
		);
	}

	/**
	 * Whether the site keeps the record of students and mentors.
	 *
	 * @return bool
	 */
	private static function site_keeps_people() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * A sentence of markup as plain words, for a hint, which escapes what it prints.
	 *
	 * @param string $html The sentence, which may hold tags.
	 * @return string
	 */
	public static function plain( $html ) {
		return html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
	}

	/* ---- What the card's last Save said ---- */

	/**
	 * What the last Save of this card said: what was saved, then each setting that was not, with why and a link to its
	 * control.
	 *
	 * @param string $set The card.
	 */
	private static function render_messages( $set ) {
		$said     = array();
		$refused  = self::$kept['problems'];
		$changed  = WPCPM_Flash::take( WPCPM_Settings_Screen::kept_channel( $set ) );
		$statuses = 'students-on-program' === $set ? WPCPM_Settings_Screen::status_refusals() : array();

		$changed = is_array( $changed ) ? array_filter( $changed, 'is_string' ) : array();

		if ( WPCPM_Flash::peek( 'settings-scope' ) === $set ) {
			$outcome  = (string) WPCPM_Flash::take( 'settings' );
			$outcome  = 'saved' === $outcome && array() !== $changed ? 'saved-beside' : $outcome;
			$messages = WPCPM_Settings_Screen::settings_messages( (string) WPCPM_Flash::take( 'settings-scope' ) );

			// A refused list of statuses says itself that the rest was saved, and the Partners page has no setting to
			// save: what its Save did is said below.
			if ( isset( $messages[ $outcome ] ) && array() === $statuses && 'partners-page' !== $set ) {
				$said[] = array( $messages[ $outcome ][0], $messages[ $outcome ][1], '' );
			}
		}

		foreach ( $refused as $name => $sentence ) {
			if ( isset( self::$drawn[ $name ] ) ) {
				$said[] = array( 'error', self::about( $name, $sentence ), self::$drawn[ $name ]['id'] );
			}
		}

		foreach ( $changed as $name ) {
			if ( isset( self::$drawn[ $name ] ) ) {
				$said[] = array( 'warning', self::about( $name, WPCPM_Settings_Screen::changed_elsewhere() ), self::$drawn[ $name ]['id'] );
			}
		}

		foreach ( $statuses as $name => $sentence ) {
			$said[] = array( 'warning', $sentence, isset( self::$drawn[ $name ] ) ? self::$drawn[ $name ]['id'] : '' );
		}

		if ( self::was_put_back( $set ) ) {
			$control = self::$drawn[ self::NEVER_BLANK[ $set ] ];
			$said[]  = array(
				'warning',
				sprintf(
					'answer-models' === $set
						/* translators: %s: a setting's name, such as Model. */
						? __( '%s cannot be empty, so the default was put back.', 'wpcredits-program-manager' )
						/* translators: %s: a list's name, such as Currently mentoring. */
						: __( '%s cannot be empty, so the default list was put back.', 'wpcredits-program-manager' ),
					$control['label']
				),
				$control['id'],
			);
		}

		foreach ( array_merge( $said, self::partners_message( $set ), self::language_message( $set ), self::country_message( $set ) ) as $message ) {
			self::say( $message[0], $message[1], $message[2] );
		}
	}

	/**
	 * Whether the last Save left the card's setting that may not be empty so, and its default went back in.
	 *
	 * In wp-admin the plugin's own notice says so (`WPCPM_Settings::render_notices()`), which the dashboard never prints.
	 *
	 * @param string $set The card.
	 * @return bool
	 */
	private static function was_put_back( $set ) {
		$name     = isset( self::NEVER_BLANK[ $set ] ) ? self::NEVER_BLANK[ $set ] : '';
		$restored = is_admin() || '' === $name ? array() : WPCPM_Flash::peek( 'settings-defaults' );

		if ( ! is_array( $restored ) || ! in_array( $name, $restored, true ) ) {
			return false;
		}

		WPCPM_Flash::take( 'settings-defaults' );

		return true;
	}

	/**
	 * A sentence about one setting, with the setting's name before it.
	 *
	 * @param string $name     A setting the card has drawn.
	 * @param string $sentence The sentence.
	 * @return string
	 */
	private static function about( $name, $sentence ) {
		/* translators: 1: a setting's name, 2: a sentence about it, such as why it was not saved. */
		return sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), self::$drawn[ $name ]['label'], $sentence );
	}

	/**
	 * One message: the dashboards' own on the Administrator Dashboard, a notice in wp-admin.
	 *
	 * @param string $tone `success`, `info`, `warning` or `error`.
	 * @param string $text What it says.
	 * @param string $lead The ID of the control it is about, or ''.
	 */
	public static function say( $tone, $text, $lead = '' ) {
		if ( ! is_admin() ) {
			echo WPCPM_Dashboard_Card::message( $tone, $text, 'wpcpm-dashboard__message', $lead ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().

			return;
		}

		printf(
			'<div class="notice notice-%1$s inline"><p>%2$s</p></div>',
			esc_attr( $tone ),
			'' !== $lead ? WPCPM_Form_Errors::link( $lead, $text ) : esc_html( $text ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::link().
		);
	}
}
