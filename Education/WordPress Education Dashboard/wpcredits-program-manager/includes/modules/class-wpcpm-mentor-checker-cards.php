<?php
/**
 * The Mentor Status Checker's four cards on the Settings page, under Mentors.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fields of the checker's cards, which `WPCPM_Settings_Cards` draws among the others.
 *
 * Each card is a set of its own (`WPCPM_Settings::scopes()`), so the daily check, the Slack messages, how a profile is
 * read and the mentors in Airtable are saved apart. The last is drawn only while Airtable keeps the mentors' record: its
 * three settings keep their values unseen after that.
 */
final class WPCPM_Mentor_Checker_Cards {

	/** The daily check. */
	const DAILY = 'mentor-check';

	/** The Slack webhook and the channel the message names. */
	const SLACK = 'mentor-check-slack';

	/** Which course is looked for, and how a profile is read. */
	const PROFILES = 'mentor-check-profiles';

	/** The mentors in Airtable. */
	const AIRTABLE = 'mentor-check-airtable';

	/**
	 * The four cards' names.
	 *
	 * @return array<string, string>
	 */
	public static function titles() {
		return array(
			self::DAILY    => __( 'Mentor Status Checker', 'wpcredits-program-manager' ),
			self::SLACK    => __( 'Slack messages', 'wpcredits-program-manager' ),
			self::PROFILES => __( 'How the check reads a profile', 'wpcredits-program-manager' ),
			self::AIRTABLE => __( 'Mentors in Airtable', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What each is for, in a sentence under its name.
	 *
	 * @return array<string, string>
	 */
	public static function leads() {
		return array(
			self::DAILY    => __( 'Whether the site looks every day for selected applicants who have completed the mentor course, and what it does when it finds one.', 'wpcredits-program-manager' ),
			self::SLACK    => __( 'Where the site tells the team about new mentors, and about institutions that reach Confirmed.', 'wpcredits-program-manager' ),
			self::PROFILES => __( 'Which course the check looks for on a WordPress.org profile. Change it only when the course moves, or when completed courses stop being found.', 'wpcredits-program-manager' ),
			self::AIRTABLE => __( 'Which mentors in Airtable the check reads, and what it writes there.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What the card that starts closed holds, for its head.
	 *
	 * @param array $settings Current settings.
	 * @return string
	 */
	public static function phrase( array $settings ) {
		/* translators: %s: a course's title. */
		return sprintf( __( 'Course: %s', 'wpcredits-program-manager' ), (string) $settings['checker_course_title'] );
	}

	/**
	 * Where a check is started and its results are: the checker's page on the Administrator Dashboard, and its wp-admin
	 * screen while the dashboard has no page.
	 *
	 * @return string Not escaped.
	 */
	public static function page_url() {
		if ( class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return (string) WPCPM_Administrators_Dashboard::view_url( 'mentor-status-checker' );
		}

		return admin_url( 'admin.php?page=wpcpm-tool-mentor-status-checker' );
	}

	/**
	 * Draw one card's fields.
	 *
	 * @param string $set      One of the four cards.
	 * @param array  $settings Current settings.
	 */
	public static function render_fields( $set, array $settings ) {
		switch ( $set ) {
			case self::DAILY:
				self::daily( $settings );
				break;
			case self::SLACK:
				self::slack( $settings );
				break;
			case self::PROFILES:
				self::profiles( $settings );
				break;
			case self::AIRTABLE:
				self::airtable( $settings );
				break;
		}
	}

	/**
	 * The daily check, and the way to a check of one's own.
	 *
	 * @param array $settings Current settings.
	 */
	private static function daily( array $settings ) {
		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		WPCPM_Settings_Cards::box(
			'checker_cron_enabled',
			__( 'Check every day', 'wpcredits-program-manager' ),
			__( 'Once a day the site reads the WordPress.org profile of every applicant who is selected.', 'wpcredits-program-manager' ),
			$settings
		);
		WPCPM_Settings_Cards::box(
			'checker_cron_promotes',
			__( 'Let the daily check make mentors', 'wpcredits-program-manager' ),
			__( 'It makes a mentor of everyone it finds ready at once and invites them by email. While this is off, they wait under Ready until you choose them.', 'wpcredits-program-manager' ),
			$settings
		);
		echo '</div>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_UI::intro().
		echo WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Start a check, or see what the last one found', 'wpcredits-program-manager' ) . '</a>' );
	}

	/**
	 * The Slack webhook, a secret: whether one is saved is said, and nothing of it is drawn. Blank keeps it, and the word
	 * remove takes it away (`WPCPM_Settings::write()`).
	 *
	 * @param array $settings Current settings.
	 */
	private static function slack( array $settings ) {
		$saved = '' !== (string) $settings['checker_slack_webhook'];
		$label = __( 'Slack webhook', 'wpcredits-program-manager' );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_UI.
		echo WPCPM_UI::intro(
			'',
			'',
			'',
			$saved
				? WPCPM_UI::tag( __( 'Webhook saved', 'wpcredits-program-manager' ), 'green' ) . ' ' . esc_html__( 'The messages go to the channel it was made for.', 'wpcredits-program-manager' )
				: WPCPM_UI::tag( __( 'No webhook', 'wpcredits-program-manager' ) ) . ' ' . esc_html__( 'The site sends nothing to Slack.', 'wpcredits-program-manager' ),
			'wpcpm-settings__state'
		);
		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		echo WPCPM_UI::field(
			array(
				'id'      => WPCPM_Settings_Cards::control( 'checker_slack_webhook', $label ),
				'name'    => 'checker_slack_webhook',
				'label'   => $label,
				'value'   => '',
				'hint'    => $saved
					? __( 'Leave the box empty to keep the one saved, which is never shown. Paste another address to replace it, or type remove to take it away.', 'wpcredits-program-manager' )
					: __( 'Paste the address Slack shows when you add an incoming webhook for the channel.', 'wpcredits-program-manager' ),
				'attrs'   => array(
					'placeholder'  => 'https://hooks.slack.com/...',
					'autocomplete' => 'off',
				),
				'problem' => WPCPM_Settings_Cards::problem( 'checker_slack_webhook' ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		WPCPM_Settings_Cards::text(
			'checker_slack_channel',
			__( 'Channel to add new mentors to', 'wpcredits-program-manager' ),
			__( 'The message about new mentors names it, so the team knows where to add them.', 'wpcredits-program-manager' ),
			'text',
			(string) $settings['checker_slack_channel'],
			'#mentors'
		);
		echo '</div>';
	}

	/**
	 * The course and the words looked for, and how much of a profile is read and how fast.
	 *
	 * @param array $settings Current settings.
	 */
	private static function profiles( array $settings ) {
		echo '<div class="wpcpm-settings__columns">';
		// Typed, not chosen: learn.wordpress.org has no list of its courses to read.
		WPCPM_Settings_Cards::text(
			'checker_course_title',
			__( 'Course title', 'wpcredits-program-manager' ),
			__( 'Looked for in an entry that does not link to the course.', 'wpcredits-program-manager' ),
			'text',
			(string) $settings['checker_course_title']
		);
		WPCPM_Settings_Cards::text(
			'checker_course_slug',
			__( 'Last part of the course\'s address', 'wpcredits-program-manager' ),
			__( 'What follows learn.wordpress.org/course/ in its address. The check goes by it first.', 'wpcredits-program-manager' ),
			'text',
			(string) $settings['checker_course_slug']
		);
		WPCPM_Settings_Cards::text(
			'checker_completion_phrase',
			__( 'Words that say the course is completed', 'wpcredits-program-manager' ),
			__( 'They must be in the same entry as the course, so somebody who only wrote about it is not counted.', 'wpcredits-program-manager' ),
			'text',
			(string) $settings['checker_completion_phrase']
		);
		echo '</div>';
		WPCPM_Settings_Cards::answers(
			'checker_timeline_filter',
			__( 'What is read on a profile', 'wpcredits-program-manager' ),
			__( 'A completed course is a milestone. Choose all contributions only if completed courses stop being found.', 'wpcredits-program-manager' ),
			array(
				'meta' => __( 'Milestones only, which reads about 40% fewer pages', 'wpcredits-program-manager' ),
				'all'  => __( 'All contributions', 'wpcredits-program-manager' ),
			),
			$settings
		);
		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		WPCPM_Settings_Cards::number(
			'checker_max_pages',
			__( 'Most pages read for one person', 'wpcredits-program-manager' ),
			__( 'From 1 to 100. Somebody with a longer history is listed under Could not be read, not under Not ready.', 'wpcredits-program-manager' ),
			1,
			100,
			(int) $settings['checker_max_pages']
		);
		WPCPM_Settings_Cards::number(
			'checker_batch_size',
			__( 'People read at a time', 'wpcredits-program-manager' ),
			__( 'From 1 to 25. With fewer, the progress moves more often.', 'wpcredits-program-manager' ),
			1,
			25,
			(int) $settings['checker_batch_size']
		);
		WPCPM_Settings_Cards::number(
			'checker_request_delay',
			__( 'Wait between two pages, in milliseconds', 'wpcredits-program-manager' ),
			__( 'From 0 to 5000. A longer wait is easier on WordPress.org.', 'wpcredits-program-manager' ),
			0,
			5000,
			(int) $settings['checker_request_delay']
		);
		WPCPM_Settings_Cards::number(
			'checker_cache_ttl',
			__( 'Keep what a profile said, in seconds', 'wpcredits-program-manager' ),
			/* translators: %s: the highest number of seconds, which is 30 days. */
			sprintf( __( 'From 0 to %s, which is 30 days. 0 keeps nothing. A check you start reads again everyone who had not completed the course.', 'wpcredits-program-manager' ), (string) MONTH_IN_SECONDS ),
			0,
			MONTH_IN_SECONDS,
			(int) $settings['checker_cache_ttl']
		);
		echo '</div>';
	}

	/**
	 * The status looked for in Airtable, the status written, and the box that stops both.
	 *
	 * The box is a stop, and not "keep reading": a save that does not carry it reads as unticked, and Airtable's mentors
	 * go on being checked.
	 *
	 * @param array $settings Current settings.
	 */
	private static function airtable( array $settings ) {
		$statuses = WPCPM_Settings_Choices::mentor_statuses( $settings );
		$why      = array() === $statuses ? ' ' . WPCPM_Settings_Cards::plain( WPCPM_Settings_Rows::typed( 'status', WPCPM_Settings_Choices::why_empty( 'mentor_statuses', $settings ) ) ) : '';

		echo '<div class="wpcpm-settings__columns wpcpm-settings__columns--two">';
		self::status( 'checker_source_status', __( 'Check mentors with the status', 'wpcredits-program-manager' ), __( 'Only mentors who hold it in Airtable are checked.', 'wpcredits-program-manager' ) . $why, $statuses, $settings );
		self::status( 'checker_target_status', __( 'Give new mentors the status', 'wpcredits-program-manager' ), __( 'Written when somebody is made a mentor. The token needs data.records:write.', 'wpcredits-program-manager' ) . $why, $statuses, $settings );
		echo '</div>';
		WPCPM_Settings_Cards::box(
			'checker_skip_airtable',
			__( 'Stop checking mentors in Airtable', 'wpcredits-program-manager' ),
			__( 'Tick it once no mentor in Airtable holds the first status. Until then, mentors selected in Airtable are checked too.', 'wpcredits-program-manager' ),
			$settings
		);
	}

	/**
	 * A status chosen from Airtable's list, or typed while there is no list to choose from.
	 *
	 * @param string $name     The setting.
	 * @param string $label    Its name.
	 * @param string $hint     What it does.
	 * @param array  $statuses Value => words; empty for a line to type in.
	 * @param array  $settings Current settings.
	 */
	private static function status( $name, $label, $hint, array $statuses, array $settings ) {
		$value = (string) $settings[ $name ];

		if ( array() === $statuses ) {
			WPCPM_Settings_Cards::text( $name, $label, $hint, 'text', $value );

			return;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		echo WPCPM_UI::field(
			array(
				'type'    => 'select',
				'id'      => WPCPM_Settings_Cards::control( $name, $label ),
				'name'    => $name,
				'label'   => $label,
				'value'   => $value,
				// The one stored stays on the list though Airtable no longer has it, so a Save cannot lose it unseen.
				'options' => $statuses + array( $value => $value ),
				'hint'    => $hint,
				'problem' => WPCPM_Settings_Cards::problem( $name ),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
