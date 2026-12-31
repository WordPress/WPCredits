<?php
/**
 * One action for several applications of the Administrator Dashboard's Mentor applications view.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentor applications' `WPCPM_Bulk` (1.123.141): The course is completed.
 *
 * Each application is done by the code of its own page (`WPCPM_Mentor_Application_Queue::complete()`), so the account, the
 * record, the invitation and the history are the same. The other decisions are taken one at a time, since each is about
 * what one person wrote. The screens are `WPCPM_Mentor_Applications_Bulk_View`.
 */
final class WPCPM_Mentor_Applications_Bulk extends WPCPM_Bulk {

	/** The action, and the group of the bar: `WPCPM_Mentor_Applications_Bulk_View` says its name. */
	const COMPLETE = 'complete';
	const COURSE   = 'course';

	/** The name an Administrator's draft is kept under, and the lock a press takes it under. */
	const KEPT = 'mentor-applications-bulk';
	const LOCK = 'wpcpm_mapp_bulk_lock_';

	/**
	 * Every action, in the order the bar draws them.
	 *
	 * @return array<string, array{label: string, kind: string, group: string}>
	 */
	public static function actions(): array {
		return array(
			self::COMPLETE => array(
				'label' => __( 'The course is completed', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'group' => self::COURSE,
			),
		);
	}

	/**
	 * What an application of the list can be selected for. The page to check reads each one again.
	 *
	 * @param string $state The application's state.
	 * @return string[] Actions; none for a state that waits for no course, and none while nobody is made a mentor.
	 */
	public static function can( string $state ): array {
		return WPCPM_Mentor_Application::STATE_SELECTED === $state && WPCPM_Mentor_Activation::enabled() ? array( self::COMPLETE ) : array();
	}

	/**
	 * The applications of some IDs as they are now, by ID.
	 *
	 * @param string[] $keys The IDs.
	 * @return array[]
	 */
	protected static function records( array $keys ): array {
		$all = array();
		$out = array();

		// One read for them all. One taken for spam since is nobody's to select, so nothing is said of it.
		foreach ( WPCPM_Mentor_Application::listed( array_diff( WPCPM_Mentor_Application::states(), array( WPCPM_Mentor_Application::STATE_SPAM ) ) ) as $post ) {
			$all[ (int) $post->ID ] = $post;
		}

		foreach ( $keys as $key ) {
			$post = $all[ (int) $key ] ?? null;

			if ( null !== $post ) {
				$out[ $key ] = array(
					'key'     => (string) $key,
					'post'    => $post,
					'state'   => (string) WPCPM_Mentor_Application::state_of( $post ),
					'user_id' => 0,
				);
			}
		}

		return $out;
	}

	/**
	 * Where the welcome goes: the application's own address, and the account it was linked to already, if any.
	 *
	 * @param array $record The application.
	 * @return array{0: int, 1: string} The account's ID, 0 for none, and the address.
	 */
	protected static function reached( array $record ): array {
		return array( (int) WPCPM_Mentor_Application::user_of( $record['post'] ), (string) WPCPM_Mentor_Application::email_of( $record['post'] ) );
	}

	/**
	 * Why an action does not fit an application; '' when it does.
	 *
	 * @param string $action The action.
	 * @param array  $record The application.
	 * @param array  $fact   What is known of the account's invitation, which this action does not ask.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	protected static function unfit( string $action, array $record, array $fact ): string {
		unset( $fact );

		if ( WPCPM_Mentor_Application::STATE_SELECTED !== $record['state'] ) {
			/* translators: %s: applicants' names, with commas. */
			return __( 'They are not waiting for the course: %s.', 'wpcredits-program-manager' );
		}

		/* translators: %s: applicants' names, with commas. */
		return array() === self::can( $record['state'] ) ? __( 'Make mentors from applications is off in Settings, so nobody is made a mentor: %s.', 'wpcredits-program-manager' ) : '';
	}

	/**
	 * An applicant as a sentence names them.
	 *
	 * @param array $record The application.
	 * @return string
	 */
	public static function name_of( array $record ): string {
		$name = trim( (string) WPCPM_Mentor_Application::name_of( $record['post'] ) );

		return '' !== $name ? $name : (string) WPCPM_Mentor_Application::reference_of( $record['post'] );
	}

	/**
	 * Make one applicant a mentor, as their own page does.
	 *
	 * @param string                $action The action.
	 * @param array                 $record The application.
	 * @param array<string, string> $typed  `note`, how the Administrator knows.
	 * @param int                   $actor  The Administrator.
	 * @return array As `WPCPM_Bulk::one()` says.
	 */
	protected static function one( string $action, array $record, array $typed, int $actor ): array {
		$note    = (string) ( $typed['note'] ?? '' );
		$refused = WPCPM_Mentor_Application_Queue::note_refusal( $note, false );

		if ( '' !== $refused ) {
			return array( 'problems' => array( 'note' => (string) WPCPM_Mentor_Application_Queue::messages()[ $refused ][1] ) );
		}

		$came = WPCPM_Mentor_Application_Queue::complete( (int) $record['key'], $actor, trim( sanitize_textarea_field( $note ) ) );

		if ( ! $came['made'] ) {
			return 'mapp-already-mentor' === $came['status']
				/* translators: %s: applicants' names, with commas. */
				? array( 'warned' => __( 'Mentors already, so their application was only filed under Made a mentor: %s.', 'wpcredits-program-manager' ) )
				: array( 'refused' => self::why( $came['status'] ) );
		}

		$held = self::held( $came['status'] );

		return array(
			'done'   => array(
				'name'    => self::name_of( $record ),
				'invited' => '' === $held,
			),
			'warned' => $held,
		);
	}

	/**
	 * Why a new mentor was sent no invitation; '' when it is on its way.
	 *
	 * @param string $status What `WPCPM_Mentor_Application_Queue::complete()` answered.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	private static function held( string $status ): string {
		$words = array(
			/* translators: %s: applicants' names, with commas. */
			'mapp-activated-login'  => __( 'No invitation yet: an account they had was linked by its WordPress.org username alone. Open the mentor, check that the account is theirs, and invite them there: %s.', 'wpcredits-program-manager' ),
			/* translators: %s: applicants' names, with commas. */
			'mapp-activated-record' => __( 'No invitation yet: another account also answered for them. Open the mentor, check which account is theirs, and invite them there: %s.', 'wpcredits-program-manager' ),
			/* translators: %s: applicants' names, with commas. */
			'mapp-activated-busy'   => __( 'No invitation yet: the queue was busy. Open the mentor and invite them there: %s.', 'wpcredits-program-manager' ),
			/* translators: %s: applicants' names, with commas. */
			'mapp-activated-admin'  => __( 'No invitation, because they are Administrators and sign in already: %s.', 'wpcredits-program-manager' ),
		);

		return $words[ (string) preg_replace( '/-refused\z/', '', $status ) ] ?? '';
	}

	/**
	 * Why an applicant was not made a mentor.
	 *
	 * @param string $status What `WPCPM_Mentor_Application_Queue::complete()` answered.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	private static function why( string $status ): string {
		switch ( $status ) {
			case 'mapp-busy':
				/* translators: %s: applicants' names, with commas. */
				return __( 'Another request was working on their application at that moment. Try again in a minute: %s.', 'wpcredits-program-manager' );
			case 'mapp-no-account':
				/* translators: %s: applicants' names, with commas. */
				return __( 'Their account could not be made, so they still wait. The reason is on their page: %s.', 'wpcredits-program-manager' );
			case 'mapp-off':
				/* translators: %s: applicants' names, with commas. */
				return __( 'Make mentors from applications is off in Settings, so nobody is made a mentor: %s.', 'wpcredits-program-manager' );
			case 'mapp-frozen':
				/* translators: %s: applicants' names, with commas. */
				return __( 'The record takes no change at this moment, so they still wait: %s.', 'wpcredits-program-manager' );
		}

		return self::changed();
	}

	/**
	 * Do the work with one rebuild of the lists at its end, then send the Mentor Status Checker's message to Slack, which
	 * each new mentor adds a line to.
	 *
	 * @param callable $work The work.
	 * @return array What it answered.
	 */
	protected static function together( callable $work ): array {
		$out = WPCPM_People_Views::batch( $work );

		if ( array() !== $out['done'] ) {
			WPCPM_Mentor_Checker_Slack::flush();
		}

		return $out;
	}

	/**
	 * The words for a press nothing came of.
	 *
	 * @return array<string, string>
	 */
	protected static function refusals(): array {
		return array(
			'action' => __( 'Press the button of the bar.', 'wpcredits-program-manager' ),
			/* translators: 1: how many applicants were selected, 2: the most one press can take. */
			'many'   => __( 'You selected %1$s applicants, and %2$s is the most at once. Search for some of them first.', 'wpcredits-program-manager' ),
			'none'   => __( 'Select at least one applicant first.', 'wpcredits-program-manager' ),
		);
	}
}
