<?php
/**
 * Need help? and the AI Mentor on the Settings page: their settings, their counts, how answers are made and a question to try.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page **Need help? and AI Mentor** of Settings, the one place for everything an Administrator does about them.
 *
 * Three of its parts are cards of `WPCPM_Settings_Cards`, which draws each one's form and its Save: `need-help`,
 * `ai-mentor` and `answer-models`. This class draws what is in them, the folds beside them, and what is wrong, over them all.
 *
 * **Only `handle_try()` asks the provider for text.** Drawing the page asks at most whether it offers the model, as often as
 * the kept check allows (`WPCPM_AI_Call::provider()`), and no key is drawn: it stays in WordPress's Settings > Connectors.
 *
 * The page is drawn on the Administrator Dashboard and, while the dashboard has no page, on the tool's screen in wp-admin
 * (`WPCPM_Handbook::render_admin_page()`).
 */
final class WPCPM_Help_Settings {

	/** The page's name among the pages of Settings, a key of `WPCPM_Settings_Cards::GROUPS`. */
	const GROUP = 'help';

	/** The folds that hold no setting, by their anchors. */
	const FOLD_QUESTIONS = 'wpcpm-help-questions';
	const FOLD_MESSAGES  = 'wpcpm-help-messages';
	const FOLD_TRY       = 'wpcpm-help-try';

	/** The `admin-post.php` action of Try a question, and its nonce's. */
	const ACTION_TRY = 'wpcpm_help_try';

	/** The box the question is typed in. */
	const FIELD_QUESTION = 'wpcpm_help_question';

	/**
	 * What a question and its answer wait under for the fold, with the account's number after it: a transient of
	 * `WPCPM_Handbook_Answer::KEPT_SECONDS`, not a flash, so a question nobody came back for is not kept with the account.
	 * It begins as the answers kept for a reload do, which the uninstall deletes.
	 */
	const KEPT_TRY = WPCPM_Handbook_Answer::KEPT_PREFIX . 'try_';

	/**
	 * The way of its press.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_TRY, array( __CLASS__, 'handle_try' ) );
	}

	/**
	 * The page's address, at one of its parts.
	 *
	 * @param string $anchor The part's anchor, or ''.
	 * @return string Not escaped.
	 */
	public static function url( $anchor = '' ) {
		return WPCPM_Settings_View::group_url( self::GROUP ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/**
	 * The address of How answers are made, where the index is rebuilt.
	 *
	 * @return string Not escaped.
	 */
	public static function answers_url() {
		return WPCPM_Settings_View::card_url( 'answer-models' );
	}

	/**
	 * Draw the page's parts: what is wrong, the two cards, and the folds.
	 *
	 * The ID on the whole is the anchor the links to the old screen's settings had: a browser keeps it over the redirect.
	 */
	public static function render() {
		echo '<div class="wpcpm-settings__help" id="settings">';
		self::render_problems();
		WPCPM_Settings_Cards::render( 'need-help' );
		WPCPM_Settings_Cards::render( 'ai-mentor' );
		echo '<div class="wpcpm-settings__folds">';
		WPCPM_Help_Folds::render_questions( self::FOLD_QUESTIONS );
		WPCPM_Help_Folds::render_messages( self::FOLD_MESSAGES );
		WPCPM_Settings_Cards::render( 'answer-models' );
		self::render_try();
		echo '</div></div>';
	}

	/* ---- What is wrong ---- */

	/**
	 * A line for each thing that is wrong: what, what people get meanwhile, and where to put it right. Nothing when all is well.
	 */
	private static function render_problems() {
		$connectors = admin_url( 'options-connectors.php' );
		// By the anchor alone: a press of a link to the anchor already in the address opens its fold again (dashboard-open.js).
		$answers = '#' . WPCPM_Settings_Cards::anchor( 'answer-models' );

		if ( ! WPCPM_Handbook::is_enabled() ) {
			self::problem( 'amber', __( 'Off', 'wpcredits-program-manager' ), __( 'Need help? is switched off, so it and the AI Mentor answer nobody.', 'wpcredits-program-manager' ), __( 'Switch it on', 'wpcredits-program-manager' ), '#' . WPCPM_Settings_Cards::anchor( 'need-help' ) );
		}

		switch ( WPCPM_Handbook_Answer::provider_state() ) {
			case 'not_set_up':
				self::problem( 'red', __( 'No provider', 'wpcredits-program-manager' ), __( 'No AI provider is set up. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor.', 'wpcredits-program-manager' ), __( 'Set one up in WordPress, under Settings > Connectors', 'wpcredits-program-manager' ), $connectors );
				break;
			case 'not_offered':
				/* translators: %s: the model's name. */
				self::problem( 'red', __( 'Wrong model', 'wpcredits-program-manager' ), sprintf( __( 'The AI provider does not offer the model %s. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor.', 'wpcredits-program-manager' ), WPCPM_Handbook_Answer::model() ), __( 'Choose another model', 'wpcredits-program-manager' ), $answers );
				break;
			case 'refused':
				self::problem( 'red', __( 'Refused', 'wpcredits-program-manager' ), __( 'The AI provider refused this site. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor.', 'wpcredits-program-manager' ), __( 'Check its key in WordPress, under Settings > Connectors', 'wpcredits-program-manager' ), $connectors );
				break;
			case 'unreachable':
				self::problem(
					'amber',
					__( 'AI not answering', 'wpcredits-program-manager' ),
					sprintf(
						/* translators: %d: a number of minutes. */
						__( 'The AI provider is not answering right now. People get the matching parts of the guides, without a written answer. The site asks it again within %d minutes. If this stays,', 'wpcredits-program-manager' ),
						(int) ( WPCPM_AI_Call::MODEL_RETRY / MINUTE_IN_SECONDS )
					),
					__( 'check its key in WordPress, under Settings > Connectors', 'wpcredits-program-manager' ),
					$connectors
				);
				break;
		}

		if ( ! WPCPM_Handbook_Answer::ready() ) {
			if ( WPCPM_Help_Folds::rebuilding() ) {
				self::problem( 'amber', __( 'Empty index', 'wpcredits-program-manager' ), __( 'The index of the guides is empty, and a rebuild is running now. Open this page again in a few minutes.', 'wpcredits-program-manager' ) );
			} else {
				self::problem( 'red', __( 'Empty index', 'wpcredits-program-manager' ), __( 'The index of the guides is empty, so no question finds an answer.', 'wpcredits-program-manager' ), __( 'Rebuild the index', 'wpcredits-program-manager' ), $answers );
			}
		}
	}

	/**
	 * One line of what is wrong.
	 *
	 * @param string $tone  `red` or `amber`.
	 * @param string $word  The state, in a word or two.
	 * @param string $text  What is wrong and what it means.
	 * @param string $label The link's words, or ''.
	 * @param string $href  Where it is put right.
	 */
	private static function problem( $tone, $word, $text, $label = '', $href = '' ) {
		$link = '' === $label ? '' : sprintf( ' <a href="%1$s">%2$s</a>', esc_url( $href ), esc_html( $label ) );

		echo WPCPM_UI::intro( '', '', '', WPCPM_UI::tag( $word, $tone ) . ' ' . esc_html( $text ) . $link, 'wpcpm-settings__problem' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in the parts.
	}

	/* ---- The cards' fields ---- */

	/**
	 * The card Need help?: its switch, who can ask, and its limits.
	 *
	 * @param array $settings Current settings.
	 */
	public static function need_help( array $settings ) {
		WPCPM_Settings_Cards::box(
			'handbook_enabled',
			__( 'Need help? is on', 'wpcredits-program-manager' ),
			__( 'Off: Need help? and the AI Mentor answer nobody, and the header button and the Need help? page go. Nothing is deleted: switched on again, all of it is back.', 'wpcredits-program-manager' ),
			$settings
		);
		WPCPM_Settings_Cards::answers(
			'handbook_access',
			__( 'Who can ask', 'wpcredits-program-manager' ),
			__( 'Never anybody logged out, whatever this says. Each person is answered only from the guides they may read, the FAQ and the WordPress Credits handbook.', 'wpcredits-program-manager' ),
			// Each names everybody it lets in (`WPCPM_Handbook_Assistant::user_can_ask()`), from the fewest to the most. A
			// student who graduated or dropped out keeps the Student Report Card, and with it the right to ask.
			array(
				'manage'  => __( 'Administrators only', 'wpcredits-program-manager' ),
				'mentor'  => __( 'Mentors and Administrators', 'wpcredits-program-manager' ),
				'program' => __( 'Everybody in the program: students and past students, mentors, institutions, sponsors and Administrators', 'wpcredits-program-manager' ),
				'any'     => __( 'Anybody logged in to this site', 'wpcredits-program-manager' ),
			),
			$settings
		);
		WPCPM_Settings_Cards::number(
			'handbook_limit',
			__( 'Questions per person per hour', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: 1: the most questions one person may have sent to the AI provider in a day, 2: the most for the whole site. */
				__( '0: no hourly limit. Past it a person gets only the matching parts of the guides. The AI provider gets at most %1$d questions a day from a person, %2$d in all.', 'wpcredits-program-manager' ),
				WPCPM_Handbook_Answer::person_day(),
				WPCPM_Handbook_Answer::DAILY_CAP
			),
			0,
			200,
			(int) $settings['handbook_limit']
		);
		WPCPM_Settings_Cards::box(
			'handbook_to_mentors',
			__( 'Let a student send a question to their mentor', 'wpcredits-program-manager' ),
			__( 'For a question Need help? could not answer. The mentor gets an email and sees it on the Mentor Report Card. Leave it off until mentors are told.', 'wpcredits-program-manager' ),
			$settings
		);
	}

	/**
	 * The card AI Mentor: who can use it, its limits, what it remembers, and how it speaks. The persona is saved with the
	 * card and kept in an option of its own (`WPCPM_Tutor::save_persona()`), so the mark of what the page shows, which the
	 * form carries for each of its settings, is drawn for it here.
	 *
	 * @param array $settings Current settings.
	 */
	public static function ai_mentor( array $settings ) {
		WPCPM_Settings_Cards::box(
			'tutor_on',
			__( 'AI Mentor is on', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: %d: a number of days, 90. */
				__( 'It works only while Need help? is on too. Off: nobody can use it, and the students\' notes are kept, up to %d days after their last message.', 'wpcredits-program-manager' ),
				WPCPM_Tutor_Store::KEEP_DAYS
			),
			$settings
		);
		WPCPM_Settings_Cards::answers(
			'tutor_open',
			__( 'Who can use the AI Mentor', 'wpcredits-program-manager' ),
			__( 'A student also needs a record on this site.', 'wpcredits-program-manager' ),
			array(
				WPCPM_Tutor::OPEN_STUDENTS => __( 'Every student', 'wpcredits-program-manager' ),
				WPCPM_Tutor::OPEN_LISTED   => array(
					'label' => __( 'Only the accounts listed below', 'wpcredits-program-manager' ),
					'hint'  => __( 'Students who are not on the list lose the AI Mentor, and the next nightly run deletes their AI Mentor notes.', 'wpcredits-program-manager' ),
				),
			),
			// What somebody typed and then went back from (`WPCPM_Settings_Screen::ask_about_notes()`), or what is stored.
			array( 'tutor_open' => WPCPM_Settings_Cards::typed( 'tutor_open' ) ?? WPCPM_Tutor::open_mode() )
		);
		WPCPM_Settings_Cards::area(
			'tutor_accounts',
			__( 'AI Mentor for these accounts', 'wpcredits-program-manager' ),
			__( 'Used while the list is chosen above: the logins of the student accounts, one a line. Empty: no student. Administrators can use it either way.', 'wpcredits-program-manager' ),
			implode( "\n", WPCPM_Tutor::accounts_as_typed() )
		);

		echo '<div class="wpcpm-settings__row">';
		WPCPM_Settings_Cards::number( 'tutor_turns', __( 'Messages a day for each student', 'wpcredits-program-manager' ), __( 'From 1 to 200.', 'wpcredits-program-manager' ), 1, 200, (int) $settings['tutor_turns'] );
		WPCPM_Settings_Cards::number( 'tutor_site_turns', __( 'Messages a day for all students together', 'wpcredits-program-manager' ), __( 'From 1 to 10,000.', 'wpcredits-program-manager' ), 1, 10000, WPCPM_Tutor::site_turns_setting() );
		echo '</div>';

		WPCPM_Settings_Cards::box(
			'tutor_memory',
			__( 'Remember what each student worked on between sessions', 'wpcredits-program-manager' ),
			__( 'Off: no new notes, earlier sessions are left out of its replies, and their fold on the Student Report Card is hidden. What is stored is not deleted.', 'wpcredits-program-manager' ),
			$settings
		);

		$persona = (string) get_option( WPCPM_Tutor::OPT_PERSONA, '' );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI.
		echo WPCPM_UI::inner_open(
			array(
				'title'  => __( 'How the AI Mentor speaks', 'wpcredits-program-manager' ),
				'second' => self::persona_said(),
				'open'   => WPCPM_Settings_Cards::is_noted( WPCPM_Tutor::FIELD_PERSONA ),
			)
		);
		// While none is saved the box is empty and the default speaks: shown, never as the value, and whole on a phone too.
		WPCPM_Settings_Cards::area(
			WPCPM_Tutor::FIELD_PERSONA,
			__( 'AI Mentor persona', 'wpcredits-program-manager' ),
			__( 'Empty: the words in the box. The program\'s fixed rules are added after it. Students can make the AI Mentor repeat this, so keep anything private out of it.', 'wpcredits-program-manager' ),
			$persona,
			WPCPM_Tutor::default_persona(),
			7
		);
		printf( '<input type="hidden" name="%1$s[%2$s]" value="%3$s">', esc_attr( WPCPM_Settings::FIELD_DRAWN ), esc_attr( WPCPM_Tutor::FIELD_PERSONA ), esc_attr( WPCPM_Tutor::persona_mark( $persona ) ) );
		echo WPCPM_UI::inner_close();
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * What the head of the persona's fold says: the last save that changed it, when and by whom, or that the default speaks.
	 *
	 * @return string
	 */
	private static function persona_said() {
		$saves = is_callable( array( 'WPCPM_Institution_Audit', 'tutor_persona_saves' ) ) ? WPCPM_Institution_Audit::tutor_persona_saves( 1 ) : array();

		if ( empty( $saves[0]['time'] ) ) {
			return '' === trim( (string) get_option( WPCPM_Tutor::OPT_PERSONA, '' ) ) ? __( 'In the default way', 'wpcredits-program-manager' ) : __( 'In your own words', 'wpcredits-program-manager' );
		}

		$user = ! empty( $saves[0]['actor'] ) ? get_userdata( (int) $saves[0]['actor'] ) : false;

		return sprintf(
			/* translators: 1: the day, in the site's date format, 2: the name of the account that saved it. */
			__( 'Last changed on %1$s by %2$s', 'wpcredits-program-manager' ),
			wp_date( (string) get_option( 'date_format' ), (int) $saves[0]['time'] ),
			$user instanceof WP_User ? $user->display_name : __( 'an account no longer on the site', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The card How answers are made: the model, and the one asked when it does not answer.
	 *
	 * @param array $settings Current settings.
	 */
	public static function models( array $settings ) {
		$model = (string) WPCPM_Settings::defaults()['handbook_model'];

		echo '<div class="wpcpm-settings__columns">';
		self::model(
			'handbook_model',
			__( 'Model', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: %s: the name of the model the plugin uses by default. */
				__( 'Its name as the provider lists it. Leave it as %s unless you have a reason: that name always means the provider\'s current model.', 'wpcredits-program-manager' ),
				$model
			),
			(string) $settings['handbook_model'],
			array()
		);
		self::model(
			'handbook_backup_model',
			__( 'Backup model', 'wpcredits-program-manager' ),
			__( 'Need help? and the AI Mentor ask this one when the model is busy or does not answer in time. It has to be a model of the same provider. Empty: none.', 'wpcredits-program-manager' ),
			(string) $settings['handbook_backup_model'],
			array( '' => __( 'None', 'wpcredits-program-manager' ) )
		);
		echo '</div>';
	}

	/**
	 * A model: a box to type in, or a list once the provider lists more than the default, which alone would be no choice.
	 *
	 * @param string $name  The setting.
	 * @param string $label Its name.
	 * @param string $hint  What it does.
	 * @param string $value The model stored.
	 * @param array  $first What the list starts with: value => words.
	 */
	private static function model( $name, $label, $hint, $value, array $first ) {
		$listed  = WPCPM_Settings_Choices::models();
		$default = (string) WPCPM_Settings::defaults()[ $name ];

		if ( array() === array_diff( array_map( 'strval', array_keys( $listed ) ), array( (string) WPCPM_Settings::defaults()['handbook_model'] ) ) ) {
			WPCPM_Settings_Cards::text( $name, $label, $hint, 'text', $value );

			return;
		}

		foreach ( $listed as $model => $words ) {
			/* translators: %s: the name of the model the plugin uses by default. */
			$first[ $model ] = $default === (string) $model ? sprintf( __( '%s (default)', 'wpcredits-program-manager' ), $words ) : $words;
		}

		WPCPM_Settings_Cards::pick( $name, $label, $hint, $first + array( $value => $value ), $value );
	}

	/* ---- Try a question ---- */

	/**
	 * The fold Try a question: the answer to the last press, once, and the box.
	 */
	private static function render_try() {
		$tried    = self::take_tried();
		$question = isset( $tried['question'] ) ? (string) $tried['question'] : '';

		WPCPM_Help_Folds::open( self::FOLD_TRY, __( 'Try a question', 'wpcredits-program-manager' ), '', array() !== $tried );

		if ( array() !== $tried && '' === $question ) {
			WPCPM_Settings_Cards::say( 'error', __( 'Type a question, then press Ask.', 'wpcredits-program-manager' ), self::FIELD_QUESTION );
		} elseif ( array() !== $tried ) {
			self::render_answer( $question, isset( $tried['answer'] ) && is_array( $tried['answer'] ) ? $tried['answer'] : array() );
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI.
		printf(
			'<form class="wpcpm-settings__fields" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"><input type="hidden" name="action" value="%3$s">%4$s%5$s%6$s%7$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Asking', 'wpcredits-program-manager' ),
			esc_attr( self::ACTION_TRY ),
			WPCPM_UI::nonce( self::ACTION_TRY, '_wpnonce', false ),
			WPCPM_UI::field(
				array(
					'id'    => self::FIELD_QUESTION,
					'name'  => self::FIELD_QUESTION,
					'label' => __( 'Your question', 'wpcredits-program-manager' ),
					'value' => $question,
					'hint'  => __( 'You are answered as an Administrator, from every guide. A student is answered only from what students may read.', 'wpcredits-program-manager' ),
					'attrs' => array(
						'maxlength'    => WPCPM_Handbook_Assistant::MAX_LENGTH,
						'placeholder'  => __( 'How does a student get their certificate?', 'wpcredits-program-manager' ),
						'autocomplete' => 'off',
					),
				)
			),
			WPCPM_UI::intro( __( 'Each press sends one question to the AI provider, which costs money. It counts toward your own limit.', 'wpcredits-program-manager' ), 'muted' ),
			WPCPM_UI::actions( array( WPCPM_UI::button( array( 'label' => __( 'Ask', 'wpcredits-program-manager' ) ) ) ) )
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		WPCPM_Help_Folds::close();
	}

	/**
	 * What the last press of Ask left for this account, once: it is deleted as it is read.
	 *
	 * @return array `question` and `answer`, or empty when nothing waits or it waited past its time.
	 */
	private static function take_tried() {
		$key   = self::KEPT_TRY . get_current_user_id();
		$tried = get_transient( $key );

		if ( ! is_array( $tried ) ) {
			return array();
		}

		delete_transient( $key );

		// The time is kept with it, so ten minutes are ten whatever a cache does with the transient's own.
		return isset( $tried['at'] ) && time() - (int) $tried['at'] < WPCPM_Handbook_Answer::KEPT_SECONDS ? $tried : array();
	}

	/**
	 * An answer, with where it comes from.
	 *
	 * @param string $question What was asked.
	 * @param array  $answer   What `WPCPM_Handbook_Answer::ask()` gave.
	 */
	private static function render_answer( $question, array $answer ) {
		if ( ! empty( $answer['unsourced'] ) ) {
			WPCPM_Settings_Cards::say( 'warning', __( 'This answer does not point to a passage of the guides, so it could not be checked against them. Treat it as unconfirmed.', 'wpcredits-program-manager' ) );
		}

		/* translators: %s: the question asked. */
		WPCPM_Settings_Cards::say( ! empty( $answer['generated'] ) ? 'success' : 'info', sprintf( __( 'The answer to: %s', 'wpcredits-program-manager' ), $question ) );

		if ( ! empty( $answer['notice'] ) ) {
			/* translators: %s: why, as "no AI provider is set up in Settings > Connectors". */
			echo WPCPM_UI::intro( sprintf( __( 'Why there is no written answer: %s.', 'wpcredits-program-manager' ), rtrim( (string) $answer['notice'], '.' ) ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		printf( '<div class="wpcpm-settings__answer">%s</div>', wp_kses_post( wpautop( WPCPM_Handbook_Answer::to_html( isset( $answer['text'] ) ? (string) $answer['text'] : '' ) ) ) );

		if ( empty( $answer['sources'] ) || ! is_array( $answer['sources'] ) ) {
			return;
		}

		echo WPCPM_UI::heading( __( 'Sources', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		echo '<ol class="wpcpm-settings__cited">';

		foreach ( $answer['sources'] as $source ) {
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>%3$s</li>',
				esc_url( (string) ( $source['link'] ?? '' ) ),
				esc_html( (string) ( $source['title'] ?? '' ) ),
				! empty( $source['extract'] ) ? '<br>' . esc_html( (string) $source['extract'] ) : ''
			);
		}

		echo '</ol>';
	}

	/**
	 * A press of Ask: one question, asked afresh as the Administrator who pressed, within the limits everybody has, and back
	 * to the fold with the answer. Never the answer kept for a reload: a question is tried to see what a change does.
	 *
	 * The capability first, then the method, then the nonce, then the question. Only the button's own form gets this far, so
	 * a link followed or fetched ahead costs nothing.
	 */
	public static function handle_try() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Ask from the box under Try a question, on the Settings page of the Administrator Dashboard.', 'wpcredits-program-manager' ), 405 );
		}

		check_admin_referer( self::ACTION_TRY );

		$question = trim( mb_substr( WPCPM_Request::posted_text( self::FIELD_QUESTION ), 0, WPCPM_Handbook_Assistant::MAX_LENGTH ) );

		$answer = '' === $question ? array() : WPCPM_Handbook_Answer::ask( $question );

		set_transient(
			self::KEPT_TRY . get_current_user_id(),
			array(
				'at'       => time(),
				'question' => $question,
				'answer'   => $answer,
			),
			WPCPM_Handbook_Answer::KEPT_SECONDS
		);

		wp_safe_redirect( self::url( self::FOLD_TRY ) );
		exit;
	}
}
