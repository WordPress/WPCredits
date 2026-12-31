<?php
/**
 * The jobs in the Administrator guide that a place on the dashboards links to.
 *
 * An Administrator who looks at a card that waits for a decision can press one small link, How to do
 * this, to reach that job's numbered steps in the guide. This class holds the list (a key, the id of the
 * job's heading in the built guide and the heading's words, which bin/test-guide-jobs.php checks against
 * docs/build/administrators.html) and draws the link. It finds the guide the way the Settings screen's
 * section intros do (`WPCPM_Settings_Screen::settings_guide()`): a guide that is not published gives no
 * link, and the card says nothing of it.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The guide's jobs by key, and the link to each.
 */
class WPCPM_Guide_Jobs {

	/**
	 * Key => the job's heading id in the built guide and its words, exactly.
	 */
	const JOBS = array(
		'institution-application' => array(
			'anchor' => 'review-a-school-s-application',
			'title'  => "Review a school's application",
		),
		'institution-agreement'   => array(
			'anchor' => 'review-a-signed-collaboration-agreement',
			'title'  => 'Review a signed Collaboration Agreement',
		),
		'semester-report'         => array(
			'anchor' => 'make-a-semester-report',
			'title'  => 'Make a semester report',
		),
		'institution-requests'    => array(
			'anchor' => 'handle-a-school-s-request',
			'title'  => "Handle a school's request",
		),
		'graduation'              => array(
			'anchor' => 'graduate-a-student',
			'title'  => 'Graduate a student',
		),
		'sponsor-application'     => array(
			'anchor' => 'review-a-company-s-application',
			'title'  => "Review a company's application",
		),
		'sponsor-post'            => array(
			'anchor' => 'review-a-sponsor-s-offer-or-post',
			'title'  => "Review a sponsor's offer or post",
		),
		'sponsor-offer'           => array(
			'anchor' => 'review-a-sponsor-s-offer-or-post',
			'title'  => "Review a sponsor's offer or post",
		),
		'sponsor-agreement'       => array(
			'anchor' => 'review-a-sponsor-s-signed-agreement',
			'title'  => "Review a sponsor's signed agreement",
		),
		'sponsor-event'           => array(
			'anchor' => 'review-a-sponsor-s-event',
			'title'  => "Review a sponsor's event",
		),
		'sponsor-report'          => array(
			'anchor' => 'make-a-sponsor-s-annual-report',
			'title'  => "Make a sponsor's annual report",
		),
		'cohorts'                 => array(
			'anchor' => 'read-the-cohort-timeline-do-we-need-more-mentors',
			'title'  => 'Read the cohort timeline: do we need more mentors?',
		),
		'duplicates'              => array(
			'anchor' => 'handle-two-records-for-one-person',
			'title'  => 'Handle two records for one person',
		),
		'quiet-students'          => array(
			'anchor' => 'follow-up-students-who-have-gone-quiet',
			'title'  => 'Follow up students who have gone quiet',
		),
		'add-lead'                => array(
			'anchor' => 'add-a-lead-or-make-one-an-institution',
			'title'  => 'Add a lead, or make one an institution',
		),
		'talks-change'            => array(
			'anchor' => 'change-where-a-school-s-partnership-stands',
			'title'  => "Change where a school's partnership stands",
		),
		'lead-close'              => array(
			'anchor' => 'close-reopen-or-delete-a-lead',
			'title'  => 'Close, reopen or delete a lead',
		),
		'syncs'                   => array(
			'anchor' => 'read-scheduled-tasks-and-health',
			'title'  => 'Read Scheduled tasks and health',
		),
		'emails-codes'            => array(
			'anchor' => 'check-emails-and-certificate-codes',
			'title'  => 'Check emails and certificate codes',
		),
		'mentor-application'      => array(
			'anchor' => 'review-a-mentor-application',
			'title'  => 'Review a mentor application',
		),
		'mentor-checker'          => array(
			'anchor' => 'check-who-finished-the-mentors-course',
			'title'  => "Check who finished the mentors' course",
		),
		'email-texts'             => array(
			'anchor' => 'edit-an-email',
			'title'  => 'Edit an email',
		),
		'email-footer'            => array(
			'anchor' => 'change-the-signature-footer-or-contact-address',
			'title'  => 'Change the signature, footer or contact address',
		),
		'email-log'               => array(
			'anchor' => 'see-what-the-site-sent-to-someone',
			'title'  => 'See what the site sent to someone',
		),
		'student-registration'    => array(
			'anchor' => 'review-a-registration',
			'title'  => 'Review a registration',
		),
		'student-interest'        => array(
			'anchor' => 'answer-a-student-whose-institution-is-not-in-the-program',
			'title'  => 'Answer a student whose institution is not in the program',
		),
		'track-new'               => array(
			'anchor' => 'build-and-publish-a-new-track',
			'title'  => 'Build and publish a new track',
		),
		'track-change'            => array(
			'anchor' => 'change-a-track-that-is-live',
			'title'  => 'Change a track that is live',
		),
		'track-invite'            => array(
			'anchor' => 'replace-or-remove-a-track-s-course-invitation-link',
			'title'  => "Replace or remove a track's course invitation link",
		),
		'track-certificate'       => array(
			'anchor' => 'set-a-track-s-certificate',
			'title'  => "Set a track's certificate",
		),
		'track-certificate-change' => array(
			'anchor' => 'change-or-remove-a-track-s-certificate',
			'title'  => "Change or remove a track's certificate",
		),
		'track-off'               => array(
			'anchor' => 'take-a-track-off-the-live-site',
			'title'  => 'Take a track off the live site',
		),
		// The pages of Settings, by their key in `WPCPM_Settings_Cards::GROUPS`. Each has a part that says what the page itself does not.
		'settings-forms'          => array(
			'anchor' => 'settings-public-forms',
			'title'  => 'Settings: public forms',
		),
		'settings-emails'         => array(
			'anchor' => 'settings-who-is-emailed',
			'title'  => 'Settings: who is emailed',
		),
		'settings-students'       => array(
			'anchor' => 'settings-students',
			'title'  => 'Settings: students',
		),
		'settings-mentors'        => array(
			'anchor' => 'settings-mentors',
			'title'  => 'Settings: mentors',
		),
		'settings-institutions'   => array(
			'anchor' => 'settings-institutions',
			'title'  => 'Settings: institutions',
		),
		'settings-areas'          => array(
			'anchor' => 'settings-areas',
			'title'  => 'Settings: areas',
		),
		'settings-sponsors'       => array(
			'anchor' => 'settings-sponsors',
			'title'  => 'Settings: sponsors',
		),
		'settings-help'           => array(
			'anchor' => 'settings-need-help-and-ai-mentor',
			'title'  => 'Settings: Need help? and AI Mentor',
		),
	);

	/**
	 * The guide's address, looked up once a request: a dashboard draws a dozen links, and each would
	 * otherwise ask the database for the same page. False until the first lookup, then the address, or ''
	 * for a site with no published guide.
	 *
	 * @var string|false
	 */
	private static $guide_url = false;

	/**
	 * Forget the address looked up, so the next link asks again. For a suite that changes the page.
	 */
	public static function forget() {
		self::$guide_url = false;
	}

	/**
	 * The guide's address at one job.
	 *
	 * @param string $key A key of `JOBS`.
	 * @return string The address with the job's anchor; '' for an unknown key or when the site has
	 *                no published guide.
	 */
	public static function url( $key ) {
		$key = (string) $key;

		if ( ! isset( self::JOBS[ $key ] ) ) {
			return '';
		}

		if ( false === self::$guide_url ) {
			$guide           = WPCPM_Settings_Screen::settings_guide();
			self::$guide_url = is_array( $guide ) && ! empty( $guide['url'] ) ? (string) $guide['url'] : '';
		}

		return '' === self::$guide_url ? '' : self::$guide_url . '#' . self::JOBS[ $key ]['anchor'];
	}

	/**
	 * The small link from a card to its job: How to do this, for an Administrator only.
	 *
	 * @param string $key   A key of `JOBS`.
	 * @param string $about The card's title, which a screen reader reads after the words.
	 * @param string $words Other words for the link, translated, such as How to read this for a notice that is read
	 *                      rather than done (1.123.104); '' for How to do this.
	 * @return string The link's markup, escaped; '' for a reader who cannot manage the program, an
	 *                unknown key, or a site with no published guide.
	 */
	public static function link( $key, $about = '', $words = '' ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return '';
		}

		$url = self::url( $key );

		if ( '' === $url ) {
			return '';
		}

		return sprintf(
			'<a class="wpcpm-job-link" href="%1$s">%2$s%3$s</a>',
			esc_url( $url ),
			'' === (string) $words ? esc_html__( 'How to do this', 'wpcredits-program-manager' ) : esc_html( (string) $words ),
			'' === (string) $about ? '' : '<span class="screen-reader-text">: ' . esc_html( (string) $about ) . '</span>'
		);
	}
}
