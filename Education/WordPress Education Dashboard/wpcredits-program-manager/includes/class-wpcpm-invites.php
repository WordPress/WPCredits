<?php
/**
 * The invitations on the Administrator Dashboard's lists of people.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What every list of people on the Administrator Dashboard says and asks about an invitation, so that the lists of
 * schools, students, mentors and sponsors say it the same way: when a person was invited, whether they can be sent one
 * now, what the buttons say and ask, and how far a run of them is.
 *
 * It sends nothing. Who may be invited, and when again, is the mail's (`WPCPM_Mail`); each list has its own handler,
 * which checks the nonce and the capability.
 */
final class WPCPM_Invites {

	/**
	 * What a list needs to know of some accounts' invitations, their meta read in one query.
	 *
	 * @param int[] $ids The accounts.
	 * @return array[] Each account that exists, by its ID: `user` (WP_User), `invited` (a Unix time, 0 for never), `waits`
	 *                 (its invitation is in the queue) and `held` (an activation holds it, `WPCPM_Mail::is_held()`).
	 */
	public static function facts( array $ids ): array {
		$ids   = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$queue = array_fill_keys( array_map( 'intval', WPCPM_Mail::queue() ), true );
		$out   = array();

		if ( array() === $ids ) {
			return $out;
		}

		cache_users( $ids );

		foreach ( $ids as $id ) {
			$user = get_userdata( $id );

			if ( $user instanceof WP_User ) {
				$out[ $id ] = array(
					'user'    => $user,
					'invited' => self::last( $id ),
					'waits'   => isset( $queue[ $id ] ),
					'held'    => (bool) WPCPM_Mail::is_held( $id ),
				);
			}
		}

		return $out;
	}

	/**
	 * When an account was last sent an invitation, whichever audience's it was: an account has one password.
	 *
	 * @param int $id The account.
	 * @return int A Unix time; 0 for never.
	 */
	public static function last( int $id ): int {
		$last = 0;

		foreach ( WPCPM_Mail::STAMPS as $key ) {
			$last = max( $last, (int) get_user_meta( $id, $key, true ) );
		}

		return $last;
	}

	/**
	 * Whether an account was ever sent an invitation: any stamp is there, whatever it holds, as `WPCPM_Mail::never_invited()`
	 * and the queue read them.
	 *
	 * @param int $id The account.
	 * @return bool
	 */
	public static function was( int $id ): bool {
		foreach ( WPCPM_Mail::STAMPS as $key ) {
			if ( metadata_exists( 'user', $id, $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * When a person was invited; or that they never were, that the invitation waits in the queue, or what to check first.
	 *
	 * @param array $fact One of `facts()`.
	 * @return string Escaped markup.
	 */
	public static function words( array $fact ): string {
		if ( $fact['waits'] ) {
			return esc_html__( 'Waiting to be sent', 'wpcredits-program-manager' );
		}

		if ( $fact['held'] ) {
			return esc_html__( 'On hold', 'wpcredits-program-manager' ) . WPCPM_UI::cell_sub( __( 'Check that the account is this person\'s, then press Send invite.', 'wpcredits-program-manager' ) );
		}

		$day = WPCPM_Dates::day( $fact['invited'] );

		return '' !== $day ? WPCPM_UI::whole( $day ) : esc_html__( 'Never', 'wpcredits-program-manager' );
	}

	/**
	 * Whether a person can be sent an invitation together with others: one on hold is checked and sent alone, one in the
	 * queue is on its way, and a second one needs a first.
	 *
	 * @param array $fact  One of `facts()`.
	 * @param bool  $again Whether it is a second one.
	 * @return bool
	 */
	public static function can( array $fact, bool $again ): bool {
		return ! $fact['waits'] && ! $fact['held'] && ( ! $again || $fact['invited'] > 0 );
	}

	/**
	 * What the button of one person's row says.
	 *
	 * @param array $fact One of `facts()`.
	 * @return string
	 */
	public static function act( array $fact ): string {
		return $fact['invited'] > 0 && ! $fact['held'] ? __( 'Resend invite', 'wpcredits-program-manager' ) : __( 'Send invite', 'wpcredits-program-manager' );
	}

	/**
	 * What the bar's button for several invitations says.
	 *
	 * @param bool $again Whether they are second ones.
	 * @return string
	 */
	public static function button( bool $again ): string {
		return $again ? __( 'Resend invites', 'wpcredits-program-manager' ) : __( 'Send invites', 'wpcredits-program-manager' );
	}

	/**
	 * The question before several invitations are sent. In the browser the bar says how many before it (parts.js); the
	 * server, asking on a page of its own, says it here.
	 *
	 * @param bool $again Whether they are second ones.
	 * @param int  $many  How many people are selected; 0 leaves it out.
	 * @param int  $rest  How many of them are on other pages of the list than the one the press was made on.
	 * @return string
	 */
	public static function question( bool $again, int $many = 0, int $rest = 0 ): string {
		$count = $many > 0 ? WPCPM_UI::picked( $many, $rest ) . '. ' : '';

		return $count . ( $again
			? __( 'Send every selected person a new invitation? The link in their earlier one stops working, and an email cannot be recalled.', 'wpcredits-program-manager' )
			: __( 'Send an invitation to every selected person? An email cannot be recalled.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What came of one person's invitation.
	 *
	 * @param true|WP_Error $result What the send answered.
	 * @param int           $id     The account.
	 * @return string[] The tone, then the words.
	 */
	public static function sent_one( $result, int $id ): array {
		$status = (string) WPCPM_Mail::invite_outcome( $result );
		$user   = get_user_by( 'id', $id );
		$said   = WPCPM_Mail::invite_notices()[ $status ] ?? array( 'error', WPCPM_Mail::invite_failed_message() );

		return array( (string) $said[0], 'invited' === $status && $user instanceof WP_User ? WPCPM_Mail::invited_sentence( $user->display_name ) : (string) $said[1] );
	}

	/**
	 * What came of several invitations.
	 *
	 * @param string $status `WPCPM_Accounts_Table::queue_ticked()`'s outcome.
	 * @param array  $detail Its detail.
	 * @return string[] The tone, then the words.
	 */
	public static function sent_several( string $status, array $detail ): array {
		if ( 'invites-busy' === $status ) {
			return array( 'info', __( 'The queue was busy for a moment and nothing was queued. Press the button again.', 'wpcredits-program-manager' ) );
		}

		return array( 'invites-queued' === $status ? 'success' : 'info', (string) WPCPM_Accounts_Table::selected_sentence( $detail ) );
	}

	/**
	 * What the reader's last press on a list did, once.
	 *
	 * @param string $channel The list's flash channel: `tone` and `text`, or a status of the mail's own Stop.
	 */
	public static function said( string $channel ): void {
		$said  = WPCPM_Flash::take( $channel );
		$stops = array(
			'invites-stopped'   => array( 'info', __( 'Sending stopped. Invitations already sent cannot be recalled.', 'wpcredits-program-manager' ) ),
			'invites-stop-busy' => array( 'error', __( 'The run could not be stopped this moment. Press Stop again.', 'wpcredits-program-manager' ) ),
		);

		if ( is_string( $said ) && isset( $stops[ $said ] ) ) {
			$said = array_combine( array( 'tone', 'text' ), $stops[ $said ] );
		}

		if ( is_array( $said ) && isset( $said['tone'], $said['text'] ) && '' !== (string) $said['text'] ) {
			echo WPCPM_Dashboard_Card::message( (string) $said['tone'], (string) $said['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * A run of invitations: how far it is, with a Stop, while it runs; how many it left out once it is over; and for a day
	 * that it sent every one. One queue holds the invitations of every kind of account, so Stop asks about all of them.
	 *
	 * @param string $channel The list's flash channel, on which the mail's own Stop says what it did.
	 * @param string $left    Where the list shows whom a run left out, a sentence.
	 * @param string $latest  The list's address with whom an invitation went to last first.
	 * @param string $here    The list's address as it stands, which shows how far a run is by now.
	 */
	public static function run( string $channel, string $left, string $latest, string $here ): void {
		$run = WPCPM_Mail::run();

		if ( array() === $run ) {
			return;
		}

		$progress = WPCPM_Mail::invite_progress();
		$more     = '';

		if ( ! empty( $progress['running'] ) ) {
			/* translators: %d: how many are still queued. */
			$stop = sprintf( __( 'Stop and cancel the remaining %d', 'wpcredits-program-manager' ), (int) $progress['waiting'] );
			$form = self::form( $channel, WPCPM_Mail::ACTION_STOP, $stop, __( 'Stop sending? This cancels every invitation still waiting, not only the ones to people on this list. The ones already sent cannot be recalled.', 'wpcredits-program-manager' ) );
			$text = $progress['count'] . ' ' . $progress['detail'];
			$more = ' <a href="' . esc_url( $here ) . '">' . esc_html__( 'Check again', 'wpcredits-program-manager' ) . '</a>';
		} elseif ( $run['unsent'] > 0 ) {
			$form = self::form( $channel, WPCPM_Mail::ACTION_DISMISS, __( 'Hide this', 'wpcredits-program-manager' ) );
			/* translators: 1: how many invitations a run sent, 2: how many it was to send. */
			$text = sprintf( __( 'The last run of invitations is over: %1$s of %2$s were sent.', 'wpcredits-program-manager' ), number_format_i18n( (int) $progress['sent'] ), number_format_i18n( (int) $progress['total'] ) ) . ' ' . $left;
		} elseif ( $run['finished'] > time() - DAY_IN_SECONDS ) {
			$form = self::form( $channel, WPCPM_Mail::ACTION_DISMISS, __( 'Hide this', 'wpcredits-program-manager' ) );
			/* translators: 1: how many invitations a run sent, 2: a day and a time. */
			$text = sprintf( _n( '%1$s invitation was sent, on %2$s.', 'All %1$s invitations were sent, the last one on %2$s.', (int) $progress['total'], 'wpcredits-program-manager' ), number_format_i18n( (int) $progress['total'] ), WPCPM_Dates::moment( $run['finished'] ) );
			$more = ' <a href="' . esc_url( $latest ) . '">' . esc_html__( 'See who was invited last', 'wpcredits-program-manager' ) . '</a>';
		} else {
			return;
		}

		echo WPCPM_UI::outcome( WPCPM_UI::intro( '', '', '', esc_html( $text ) . $more ), $form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in form().
	}

	/**
	 * A form of the mail's own, which comes back to the page it was pressed on.
	 *
	 * @param string $channel  The list's flash channel.
	 * @param string $action   The mail's action.
	 * @param string $button   What its button says.
	 * @param string $question What it asks first; '' for nothing.
	 * @return string Escaped markup.
	 */
	private static function form( string $channel, string $action, string $button, string $question = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . WPCPM_UI::nonce( $action )
			. WPCPM_UI::hidden_fields(
				'',
				array(
					'action'                => $action,
					WPCPM_Mail::FLASH_FIELD => $channel,
				)
			)
			. WPCPM_UI::button(
				array(
					'label'   => $button,
					'kind'    => 'secondary',
					'side'    => 'front',
					'confirm' => $question,
				)
			) . '</form>';
	}
}
