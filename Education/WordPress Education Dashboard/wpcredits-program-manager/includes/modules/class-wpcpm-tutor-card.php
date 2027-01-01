<?php
/**
 * The AI Mentor card's markup, its script and its style.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the AI Mentor card on the Student Report Card draws, once `WPCPM_Tutor::render_card()` has decided
 * who sees what: the panel for the student themselves, and the one line a manager reads on a student's card.
 *
 * The panel is drawn on the server from the transcript of the last 90 days, so a reload shows the
 * conversation as it stands, and `assets/js/tutor.js` adds each new turn to it. What was said is text,
 * on the server and in the script alike: escaped, its line breaks kept, never a reply's markup. The script
 * and its style load only on a page that draws the panel, so a manager's line and every other card load
 * neither.
 */
final class WPCPM_Tutor_Card {

	/** The handle of the card's script and of its style. */
	const HANDLE = 'wpcpm-tutor';

	/** How many turns the panel shows; the older ones of the 90 days wait behind "Show earlier". */
	const SHOWN = 30;

	/**
	 * Whether the card draws on the shared parts: only when the Report Cards surface is active and live.
	 *
	 * @return bool
	 */
	private static function parts(): bool {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Whether this request has handed the script its data: `load()` does it once, and a card drawn after it
	 * adds no second copy.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Load the card's script, its style and its data on a page that draws no card yet: the Help Center's, which
	 * fetches the card when the panel's AI Mentor view opens and starts it with `window.wpcpmTutorMount()`. Once a
	 * request. The caller has checked `WPCPM_Tutor::may_offer()`.
	 */
	public static function load(): void {
		if ( self::$loaded ) {
			return;
		}

		self::enqueue( WPCPM_Tutor::turns_a_day() );
		self::$loaded = true;
	}

	/**
	 * The panel: the heading and the line that says what the AI Mentor is, the conversation (the newest
	 * turns shown, the older ones drawn hidden), the working, failure and limit lines the script shows,
	 * the box with **Send** and the day's messages left, and the note of where the messages go, before **Send**.
	 * Past the day's limit the box and **Send** are disabled and the limit sentence is shown. The caller
	 * has checked `may_chat()`.
	 *
	 * @param WP_User $student       The account whose conversation it is: the student, who is the reader, or an
	 *                               Administrator using the AI Mentor as themselves.
	 * @param bool    $administrator Whether an Administrator is reading it on a student's card: the line that says the
	 *                               conversation is theirs is added under the intro, and no learner memory is drawn.
	 * @return string Escaped markup.
	 */
	public static function panel( WP_User $student, bool $administrator = false ): string {
		$turns  = WPCPM_Tutor::turns_a_day();
		$left   = WPCPM_Tutor::left_today( (int) $student->ID );
		$closed = $left < 1 ? ' disabled' : '';
		$all    = self::turns( WPCPM_Tutor_Store::since( (int) $student->ID, WPCPM_Tutor_Store::KEEP_DAYS ) );
		$older  = max( 0, count( $all ) - self::SHOWN );

		self::enqueue( $turns );

		if ( self::parts() ) {
			return self::panel_parts( $student, $administrator, $turns, $left, $closed, $all, $older );
		}

		$out  = '<section class="wpcpm-student__section wpcpm-tutor" id="wpcpm-tutor" data-wpcpm-tutor>';
		$out .= '<h3 class="wpcpm-student__heading" id="wpcpm-tutor-title">' . esc_html__( 'AI Mentor', 'wpcredits-program-manager' ) . '</h3>';
		$out .= '<p class="wpcpm-student__note wpcpm-tutor__intro">' . esc_html__( 'AI Mentor answers from the program\'s guides. It can be wrong; your mentor has the final word.', 'wpcredits-program-manager' ) . '</p>';

		if ( $administrator ) {
			$out .= '<p class="wpcpm-student__note wpcpm-tutor__yours">' . esc_html__( 'You are using AI Mentor as yourself, so this conversation is yours, not this student\'s.', 'wpcredits-program-manager' ) . '</p>';
		}

		// A log, so what the script adds is announced, and focusable, so a keyboard can scroll it. Hidden
		// while there is nothing in it; the script shows it with the first turn.
		$out .= '<div class="wpcpm-tutor__log" data-wpcpm-tutor-log role="log" aria-labelledby="wpcpm-tutor-title" tabindex="0"' . ( array() === $all ? ' hidden' : '' ) . '>';

		if ( $older > 0 ) {
			$out .= '<p class="wpcpm-tutor__more"><button type="button" class="wpcpm-tutor__earlier" data-wpcpm-tutor-earlier>' . esc_html__( 'Show earlier', 'wpcredits-program-manager' ) . '</button></p>';
		}

		$out .= '<ol class="wpcpm-tutor__turns" data-wpcpm-tutor-turns>';

		foreach ( $all as $index => $turn ) {
			$out .= self::turn( $turn, $index < $older );
		}

		$out .= '</ol></div>';
		$out .= '<p class="wpcpm-student__note wpcpm-tutor__working screen-reader-text" data-wpcpm-tutor-working role="status" hidden></p>';
		$out .= '<p class="wpcpm-tutor__failed" data-wpcpm-tutor-failed role="alert" hidden>' . esc_html__( 'That did not work. Try again in a moment.', 'wpcredits-program-manager' ) . '</p>';
		$out .= '<p class="wpcpm-tutor__limit" data-wpcpm-tutor-limit role="status"' . ( '' === $closed ? ' hidden' : '' ) . '>' . esc_html( WPCPM_Tutor::limit_sentence( $turns ) ) . '</p>';

		// No name on the box, so a form posted without the script carries nothing of what was typed.
		$out .= '<form class="wpcpm-tutor__form" data-wpcpm-tutor-form method="post">';
		$out .= '<label class="screen-reader-text" for="wpcpm-tutor-message">' . esc_html__( 'Your question', 'wpcredits-program-manager' ) . '</label>';
		$out .= '<textarea id="wpcpm-tutor-message" class="wpcpm-tutor__input" data-wpcpm-tutor-input rows="3" maxlength="' . (int) WPCPM_Tutor::MESSAGE_MAX . '"' . $closed . '></textarea>';
		$out .= '<p class="wpcpm-tutor__actions"><button type="submit" class="wpcpm-button" data-wpcpm-tutor-send' . $closed . '>' . esc_html__( 'Send', 'wpcredits-program-manager' ) . '</button>';
		$out .= '<span class="wpcpm-student__note wpcpm-tutor__left" data-wpcpm-tutor-left>' . esc_html( sprintf( self::left_template( $turns ), $left, $turns ) ) . '</span></p>';
		$out .= '</form>';
		$out .= '<p class="wpcpm-student__note wpcpm-tutor__footnote">' . esc_html( self::footnote() ) . '</p>';
		$out .= $administrator ? '' : self::memory_fold( $student );

		return $out . '</section>';
	}

	/**
	 * The panel on the shared parts: the same conversation, hooks and rules, using the shared block,
	 * heading, intro, field, buttons and inner fold.
	 *
	 * @param WP_User $student       The account whose conversation it is.
	 * @param bool    $administrator Whether an Administrator is reading it on a student's card.
	 * @param int     $turns         How many messages a student may send a day.
	 * @param int     $left          How many messages are left today.
	 * @param string  $closed        `' disabled'` past the limit, or `''`.
	 * @param array   $all           The conversation as turns, oldest first.
	 * @param int     $older         How many turns sit behind "Show earlier".
	 * @return string Escaped markup.
	 */
	private static function panel_parts( WP_User $student, bool $administrator, int $turns, int $left, string $closed, array $all, int $older ): string {
		$out  = '<section class="wpcpm-ui-block wpcpm-tutor" id="wpcpm-tutor" data-wpcpm-tutor>';
		$out .= '<div class="wpcpm-ui-block">';
		$out .= WPCPM_UI::heading( __( 'AI Mentor', 'wpcredits-program-manager' ), 'h3', 'wpcpm-tutor-title' );
		$out .= WPCPM_UI::intro( __( 'AI Mentor answers from the program\'s guides. It can be wrong; your mentor has the final word.', 'wpcredits-program-manager' ), '', '', '', 'wpcpm-tutor__intro' );

		if ( $administrator ) {
			$out .= WPCPM_UI::intro( __( 'You are using AI Mentor as yourself, so this conversation is yours, not this student\'s.', 'wpcredits-program-manager' ), 'muted', '', '', 'wpcpm-tutor__yours' );
		}

		// A log, so what the script adds is announced, and focusable, so a keyboard can scroll it. Hidden
		// while there is nothing in it; the script shows it with the first turn.
		$out .= '<div class="wpcpm-tutor__log" data-wpcpm-tutor-log role="log" aria-labelledby="wpcpm-tutor-title" tabindex="0"' . ( array() === $all ? ' hidden' : '' ) . '>';

		if ( $older > 0 ) {
			$out .= '<p class="wpcpm-tutor__more">' . WPCPM_UI::button(
				array(
					'label' => __( 'Show earlier', 'wpcredits-program-manager' ),
					'kind'  => 'quiet',
					'type'  => 'button',
					'side'  => 'front',
					'data'  => array( 'wpcpm-tutor-earlier' => true ),
				)
			) . '</p>';
		}

		$out .= '<ol class="wpcpm-tutor__turns" data-wpcpm-tutor-turns>';

		foreach ( $all as $index => $turn ) {
			$out .= self::turn( $turn, $index < $older, true );
		}

		$out .= '</ol></div>';
		$out .= str_replace( '<p ', '<p data-wpcpm-tutor-working role="status" hidden ', WPCPM_UI::intro( '', 'muted', '', '', 'wpcpm-tutor__working screen-reader-text' ) );
		$out .= '<p class="wpcpm-tutor__failed" data-wpcpm-tutor-failed role="alert" hidden>' . esc_html__( 'That did not work. Try again in a moment.', 'wpcredits-program-manager' ) . '</p>';
		$out .= '<p class="wpcpm-tutor__limit" data-wpcpm-tutor-limit role="status"' . ( '' === $closed ? ' hidden' : '' ) . '>' . esc_html( WPCPM_Tutor::limit_sentence( $turns ) ) . '</p>';

		$send = WPCPM_UI::button(
			array(
				'label' => __( 'Send', 'wpcredits-program-manager' ),
				'kind'  => 'primary',
				'type'  => 'submit',
				'side'  => 'front',
				'data'  => array( 'wpcpm-tutor-send' => true ),
			)
		);

		if ( '' !== $closed ) {
			$send = str_replace( 'data-wpcpm-tutor-send>', 'data-wpcpm-tutor-send disabled>', $send );
		}

		$left_line = WPCPM_UI::intro( sprintf( self::left_template( $turns ), $left, $turns ), 'muted', '', '', 'wpcpm-tutor__left' );
		$left_line = str_replace( array( '<p ', '</p>' ), array( '<span data-wpcpm-tutor-left ', '</span>' ), $left_line );

		// No name on the box, so a form posted without the script carries nothing of what was typed; the line
		// above it, shown only while JavaScript is off, says so before anything is typed (the owner, 18 Dec 2026).
		$out .= '<noscript>' . WPCPM_UI::intro( __( 'AI Mentor needs JavaScript to send your question. Turn JavaScript on in your browser, then reload this page.', 'wpcredits-program-manager' ), 'muted', '', '', 'wpcpm-tutor__noscript' ) . '</noscript>';
		$out .= '<form class="wpcpm-tutor__form" data-wpcpm-tutor-form method="post">';
		$out .= '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-tutor-message">' . esc_html__( 'Your question', 'wpcredits-program-manager' ) . '</label>';
		$out .= '<textarea id="wpcpm-tutor-message" class="wpcpm-ui-field__control wpcpm-ui-field__control--textarea wpcpm-tutor__input" data-wpcpm-tutor-input rows="3" maxlength="' . (int) WPCPM_Tutor::MESSAGE_MAX . '" aria-describedby="wpcpm-tutor-where"' . $closed . '></textarea></div>';
		// Where the messages go stands before Send, not under it: it is read before the press.
		$out .= WPCPM_UI::intro( self::footnote(), 'muted', 'wpcpm-tutor-where', '', 'wpcpm-tutor__footnote' );
		$out .= str_replace( '<div class="', '<div class="wpcpm-tutor__actions ', WPCPM_UI::actions( array( $send, $left_line ) ) );
		$out .= '</form>';
		$out .= '</div>';
		$out .= $administrator ? '' : self::memory_fold_parts( $student );

		return $out . '</section>';
	}

	/**
	 * What the student is told by the box about where their messages go, as Need help? tells its
	 * readers by its own: to the provider Connectors names, or to an outside AI service while it names
	 * none; and that they are kept, and who can read them.
	 *
	 * @return string
	 */
	private static function footnote(): string {
		$name = WPCPM_Handbook_Answer::provider_label();

		return sprintf(
			/* translators: %s: the AI provider's name, or "an outside AI service". */
			__( 'Your messages are sent to %s to write the answers. They are kept for 90 days, and the program\'s Administrators can read them. Do not type anything confidential.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : __( 'an outside AI service', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The one line a manager reads on a student's card: how many messages the student sent in the last
	 * 90 days, and **Read the transcript**, the link to the Administrators' view of that student's record;
	 * while the Administrator Dashboard has no page to link to, the count alone. With none kept there is
	 * no transcript to read, so the line says so and offers no link (13 December 2026). Never a turn's text.
	 *
	 * @param WP_User $student The student whose card it is.
	 * @param int     $kept    How many of their messages the last 90 days keep.
	 * @return string Escaped markup.
	 */
	public static function count_line( WP_User $student, int $kept ): string {
		if ( self::parts() ) {
			return self::count_line_parts( $student, $kept );
		}

		if ( $kept < 1 ) {
			return '<p class="wpcpm-student__note wpcpm-tutor__count">' . esc_html__( 'No AI Mentor messages in the last 90 days.', 'wpcredits-program-manager' ) . '</p>';
		}

		/* translators: %d: how many messages the student sent the AI Mentor in the last 90 days. */
		$count = esc_html( sprintf( _n( '%d AI Mentor message in the last 90 days.', '%d AI Mentor messages in the last 90 days.', $kept, 'wpcredits-program-manager' ), $kept ) );
		$url   = WPCPM_Administrators_Dashboard::view_url( 'ai-mentor' );

		if ( '' === $url ) {
			return '<p class="wpcpm-student__note wpcpm-tutor__count">' . $count . '</p>';
		}

		$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );

		// A student with no record yet is listed and nothing more: the link opens the list of accounts.
		if ( '' !== $record ) {
			$url = add_query_arg( 'wpcpm_tutor_record', $record, $url );
		}

		return sprintf(
			'<p class="wpcpm-student__note wpcpm-tutor__count">%1$s <a href="%2$s">%3$s</a></p>',
			$count,
			esc_url( $url ),
			esc_html__( 'Read the transcript', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The manager count line on the shared parts: the same wording and link in the shared muted intro.
	 *
	 * @param WP_User $student The student whose card it is.
	 * @param int     $kept    How many of their messages the last 90 days keep.
	 * @return string Escaped markup.
	 */
	private static function count_line_parts( WP_User $student, int $kept ): string {
		if ( $kept < 1 ) {
			return WPCPM_UI::intro( __( 'No AI Mentor messages in the last 90 days.', 'wpcredits-program-manager' ), 'muted', '', '', 'wpcpm-tutor__count' );
		}

		/* translators: %d: how many messages the student sent the AI Mentor in the last 90 days. */
		$count = sprintf( _n( '%d AI Mentor message in the last 90 days.', '%d AI Mentor messages in the last 90 days.', $kept, 'wpcredits-program-manager' ), $kept );
		$url   = WPCPM_Administrators_Dashboard::view_url( 'ai-mentor' );

		if ( '' === $url ) {
			return WPCPM_UI::intro( $count, 'muted', '', '', 'wpcpm-tutor__count' );
		}

		$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );

		// A student with no record yet is listed and nothing more: the link opens the list of accounts.
		if ( '' !== $record ) {
			$url = add_query_arg( 'wpcpm_tutor_record', $record, $url );
		}

		$html = esc_html( $count ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Read the transcript', 'wpcredits-program-manager' ) . '</a>';

		return WPCPM_UI::intro( '', 'muted', '', $html, 'wpcpm-tutor__count' );
	}

	/**
	 * The fold showing what the AI Mentor remembers about the student: the four lists and the latest
	 * session summary, drawn only on the student's own panel. Each item has a plain HTML Forget form
	 * posting its hash, and the fold ends with a Forget everything form. Empty when memory is
	 * switched off or nothing is stored.
	 *
	 * @param WP_User $student The student whose memory is drawn.
	 * @return string Escaped markup, or ''.
	 */
	private static function memory_fold( WP_User $student ): string {
		if ( ! class_exists( 'WPCPM_Tutor_Memory' ) || ! WPCPM_Tutor_Memory::is_enabled() ) {
			return '';
		}

		$uid = (int) $student->ID;

		if ( ! WPCPM_Tutor_Memory::has_memory( $uid ) ) {
			return '';
		}

		$profile  = WPCPM_Tutor_Memory::get_profile( $uid );
		$summary  = WPCPM_Tutor_Memory::latest_summary( $uid );
		$headings = WPCPM_Tutor_Memory::list_headings();
		$post_url = esc_url( admin_url( 'admin-post.php' ) );
		$referer  = wp_referer_field( false );
		$nonce    = esc_attr( wp_create_nonce( WPCPM_Tutor_Memory::ACTION_FORGET . '_' . $uid ) );

		$out  = '<details class="wpcpm-tutor__memory">';
		$out .= '<summary class="wpcpm-tutor__memory-summary">' . esc_html__( 'What the AI Mentor remembers about you', 'wpcredits-program-manager' ) . '</summary>';
		$out .= '<div class="wpcpm-tutor__memory-body">';
		$out .= '<p class="wpcpm-student__note wpcpm-tutor__memory-note">' . esc_html__( 'The AI Mentor keeps these notes from your earlier chats to help next time. Forget removes a note at once, and any session summary that repeats it. Administrators can read these notes. Your messages themselves are kept for 90 days.', 'wpcredits-program-manager' ) . '</p>';

		foreach ( $headings as $key => $heading ) {
			if ( empty( $profile[ $key ] ) ) {
				continue;
			}

			$out .= '<h4 class="wpcpm-tutor__memory-heading">' . esc_html( $heading ) . '</h4>';
			$out .= '<ul class="wpcpm-tutor__memory-list">';

			foreach ( $profile[ $key ] as $item ) {
				$out .= '<li class="wpcpm-tutor__memory-item"><span class="wpcpm-tutor__memory-text">' . esc_html( $item ) . '</span>';
				$out .= sprintf(
					' <form class="wpcpm-tutor__memory-form" method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" /><input type="hidden" name="_wpnonce" value="%3$s" />%4$s<input type="hidden" name="list" value="%5$s" /><input type="hidden" name="item" value="%6$s" /><button type="submit" class="wpcpm-tutor__forget">%7$s<span class="screen-reader-text"> %8$s</span></button></form>',
					$post_url,
					esc_attr( WPCPM_Tutor_Memory::ACTION_FORGET ),
					$nonce,
					$referer,
					esc_attr( $key ),
					esc_attr( WPCPM_Tutor_Memory::item_hash( $item ) ),
					esc_html__( 'Forget', 'wpcredits-program-manager' ),
					esc_html( $item )
				);
				$out .= '</li>';
			}

			$out .= '</ul>';
		}

		if ( is_array( $summary ) && '' !== $summary['body'] ) {
			$out .= '<h4 class="wpcpm-tutor__memory-heading">' . esc_html(
				sprintf(
					/* translators: %s: date of the session summary in the site's date format. */
					__( 'Latest session summary (%s)', 'wpcredits-program-manager' ),
					WPCPM_Tutor_Memory::format_day( (string) $summary['day'] )
				)
			) . '</h4>';
			$out .= '<p class="wpcpm-tutor__memory-text">' . esc_html( $summary['body'] ) . '</p>';
		}

		$out .= sprintf(
			'<form class="wpcpm-tutor__memory-all" method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" /><input type="hidden" name="_wpnonce" value="%3$s" />%4$s<button type="submit" class="wpcpm-tutor__forget-all">%5$s</button></form>',
			$post_url,
			esc_attr( WPCPM_Tutor_Memory::ACTION_FORGET_ALL ),
			esc_attr( wp_create_nonce( WPCPM_Tutor_Memory::ACTION_FORGET_ALL . '_' . $uid ) ),
			$referer,
			esc_html__( 'Forget everything', 'wpcredits-program-manager' )
		);

		return $out . '</div></details>';
	}

	/**
	 * The learner memory fold on the shared parts: a closed inner fold holding the explanatory intro,
	 * each non-empty category as a heading and under-facts list with quiet-danger Forget forms, the
	 * latest session summary as a note, and the danger Forget everything form.
	 *
	 * @param WP_User $student The student whose memory is drawn.
	 * @return string Escaped markup, or ''.
	 */
	private static function memory_fold_parts( WP_User $student ): string {
		if ( ! class_exists( 'WPCPM_Tutor_Memory' ) || ! WPCPM_Tutor_Memory::is_enabled() ) {
			return '';
		}

		$uid = (int) $student->ID;

		if ( ! WPCPM_Tutor_Memory::has_memory( $uid ) ) {
			return '';
		}

		$profile  = WPCPM_Tutor_Memory::get_profile( $uid );
		$summary  = WPCPM_Tutor_Memory::latest_summary( $uid );
		$headings = WPCPM_Tutor_Memory::list_headings();
		$post_url = esc_url( admin_url( 'admin-post.php' ) );

		$out  = WPCPM_UI::inner_open(
			array(
				'title' => __( 'What the AI Mentor remembers about you', 'wpcredits-program-manager' ),
			)
		);
		$out .= WPCPM_UI::intro( __( 'The AI Mentor keeps these notes from your earlier chats to help next time. Forget removes a note at once, and any session summary that repeats it. Administrators can read these notes. Your messages themselves are kept for 90 days.', 'wpcredits-program-manager' ), 'muted' );

		foreach ( $headings as $key => $heading ) {
			if ( empty( $profile[ $key ] ) ) {
				continue;
			}

			$out .= WPCPM_UI::heading( (string) $heading, 'h4' );
			$out .= WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $profile[ $key ] as $item ) {
				$forget = sprintf(
					'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" />%3$s<input type="hidden" name="list" value="%4$s" /><input type="hidden" name="item" value="%5$s" />%6$s</form>',
					$post_url,
					esc_attr( WPCPM_Tutor_Memory::ACTION_FORGET ),
					WPCPM_UI::nonce( WPCPM_Tutor_Memory::ACTION_FORGET . '_' . $uid ),
					esc_attr( (string) $key ),
					esc_attr( WPCPM_Tutor_Memory::item_hash( (string) $item ) ),
					WPCPM_UI::button(
						array(
							'label'   => __( 'Forget', 'wpcredits-program-manager' ),
							'kind'    => 'quiet-danger',
							'type'    => 'submit',
							'context' => (string) $item,
							'side'    => 'front',
						)
					)
				);
				$out   .= WPCPM_UI::row(
					array(
						'name'    => (string) $item,
						'actions' => array( $forget ),
					)
				);
			}

			$out .= WPCPM_UI::list_close();
		}

		if ( is_array( $summary ) && '' !== $summary['body'] ) {
			$out .= WPCPM_UI::heading(
				sprintf(
					/* translators: %s: date of the session summary in the site's date format. */
					__( 'Latest session summary (%s)', 'wpcredits-program-manager' ),
					WPCPM_Tutor_Memory::format_day( (string) $summary['day'] )
				),
				'h4'
			);
			$out .= WPCPM_UI::note( (string) $summary['body'] );
		}

		$out .= sprintf(
			'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" />%3$s%4$s</form>',
			$post_url,
			esc_attr( WPCPM_Tutor_Memory::ACTION_FORGET_ALL ),
			WPCPM_UI::nonce( WPCPM_Tutor_Memory::ACTION_FORGET_ALL . '_' . $uid ),
			WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Forget everything', 'wpcredits-program-manager' ),
							'kind'  => 'danger',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
		);

		return $out . WPCPM_UI::inner_close();
	}

	/**
	 * The conversation as turns, oldest first: a student's message and the reply after it. A reply with
	 * no message before it (the message gone at the 90 days' edge) and a message with no reply after it
	 * (a turn cut short) are each a turn of their own.
	 *
	 * @param array<int, array> $rows `student` and `mentor_ai` rows, oldest first, as `since()` gives them.
	 * @return array<int, array{message: array|null, reply: array|null}>
	 */
	private static function turns( array $rows ): array {
		$turns = array();

		foreach ( $rows as $row ) {
			$last = count( $turns ) - 1;

			if ( WPCPM_Tutor_Store::ROLE_STUDENT === $row['role'] ) {
				$turns[] = array(
					'message' => $row,
					'reply'   => null,
				);
			} elseif ( $last >= 0 && null === $turns[ $last ]['reply'] ) {
				$turns[ $last ]['reply'] = $row;
			} else {
				$turns[] = array(
					'message' => null,
					'reply'   => $row,
				);
			}
		}

		return $turns;
	}

	/**
	 * One turn: the student's message, then the reply with its sources under it, or under a reply with
	 * none, the line that says it is not from the program's guides. Each is named for a screen reader.
	 *
	 * @param array $turn   `message` and `reply`, each a row or null.
	 * @param bool  $hidden Whether it is one of the older turns behind "Show earlier".
	 * @param bool  $parts  Whether to draw the unsourced note with the shared parts' intro.
	 * @return string Escaped markup.
	 */
	private static function turn( array $turn, bool $hidden, bool $parts = false ): string {
		$out = '<li class="wpcpm-tutor__turn"' . ( $hidden ? ' hidden' : '' ) . '>';

		if ( null !== $turn['message'] ) {
			$out .= '<div class="wpcpm-tutor__message"><span class="screen-reader-text">' . esc_html__( 'You', 'wpcredits-program-manager' ) . '</span>' . self::text( (string) $turn['message']['body'] ) . '</div>';
		}

		if ( null !== $turn['reply'] ) {
			$sources   = self::sources( (array) $turn['reply']['sources'] );
			$unsourced = $parts
				? WPCPM_UI::intro( __( 'Not from the program\'s guides', 'wpcredits-program-manager' ), 'muted', '', '', 'wpcpm-tutor__unsourced' )
				: '<p class="wpcpm-student__note wpcpm-tutor__unsourced">' . esc_html__( 'Not from the program\'s guides', 'wpcredits-program-manager' ) . '</p>';

			$out .= '<div class="wpcpm-tutor__reply"><span class="screen-reader-text">' . esc_html__( 'AI Mentor', 'wpcredits-program-manager' ) . '</span>' . self::text( (string) $turn['reply']['body'], true );
			$out .= '' !== $sources ? $sources : $unsourced;
			$out .= '</div>';
		}

		return $out . '</li>';
	}

	/**
	 * What was said, as text: escaped, in a pre, which wraps and keeps each line break (the style) and is
	 * one of the elements core's `wptexturize()` skips, so a `--`, a `...` or a hyphen between spaces is
	 * shown as it was typed (the dashboards are blocks, rendered before `wptexturize()` runs on the page).
	 * The script draws a new reply as the same element. A page of the site that a reply names is a link to it.
	 *
	 * @param string $body  The message or the reply.
	 * @param bool   $reply Whether it is the AI Mentor's: a person's own words stay as they typed them.
	 * @return string Escaped markup.
	 */
	private static function text( string $body, bool $reply = false ): string {
		return '<pre class="wpcpm-tutor__text">' . ( $reply ? WPCPM_Answer_Links::html( $body ) : esc_html( $body ) ) . '</pre>';
	}

	/**
	 * A reply's sources, a numbered list of links to the guides they came from, source i being the reply's
	 * marker [i]; '' when none has a title and an http or https link. A source left out keeps the next
	 * one at its own number.
	 *
	 * @param array $sources Each `title` and `link`, and a fallback's `extract`, as the store keeps them, in the order of the markers.
	 * @return string Escaped markup, or ''.
	 */
	private static function sources( array $sources ): string {
		$items = '';
		$shown = 0;

		foreach ( array_values( $sources ) as $index => $source ) {
			if ( ! is_array( $source ) || empty( $source['title'] ) || empty( $source['link'] ) || ! preg_match( '#^https?://#i', (string) $source['link'] ) ) {
				continue;
			}

			$number = $index + 1;
			$items .= '<li' . ( ++$shown === $number ? '' : ' value="' . (int) $number . '"' ) . '><a href="' . esc_url( (string) $source['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $source['title'] ) . '</a>' . self::extract( $source ) . '</li>';
		}

		if ( '' === $items ) {
			return '';
		}

		return '<p class="wpcpm-tutor__sources-title">' . esc_html__( 'Sources', 'wpcredits-program-manager' ) . '</p><ol class="wpcpm-tutor__sources">' . $items . '</ol>';
	}

	/**
	 * A source's extract, the start of the passage a fallback's link goes to, under the link: in a pre, as
	 * what was said is, so core's texturizing leaves it as it is; '' when the source has none (a cited
	 * answer's sources keep none).
	 *
	 * @param array $source A source, as the store keeps it.
	 * @return string Escaped markup, or ''.
	 */
	private static function extract( array $source ): string {
		$extract = isset( $source['extract'] ) && is_string( $source['extract'] ) ? trim( $source['extract'] ) : '';

		return '' === $extract ? '' : '<pre class="wpcpm-tutor__extract">' . esc_html( $extract ) . '</pre>';
	}

	/**
	 * The line of the day's messages left, its numbers to fill in: the panel fills it, and the script
	 * fills it again after each reply. Singular or plural by the day's messages, which a page does not change.
	 *
	 * @param int $turns How many messages a student may send a day.
	 * @return string
	 */
	private static function left_template( int $turns ): string {
		/* translators: 1: how many messages the student has left today, 2: how many they may send a day. */
		return _n( '%1$d of %2$d message left today', '%1$d of %2$d messages left today', $turns, 'wpcredits-program-manager' );
	}

	/**
	 * Load the card's script and style, and hand the script the turn route, R2's send route with the
	 * REST nonce, the limits (the message's, and R2's note's, which the preview keeps to), and the words
	 * it draws: the preview's are R2's, as Need help?'s script is given them
	 * (`WPCPM_Handbook_Assistant::enqueue()`), so the hand-off reads and sends as R2's does. The question
	 * the preview holds is the route's (`WPCPM_Tutor::rest_turn()`), already as R2 keeps it.
	 *
	 * @param int $turns How many messages a student may send a day.
	 */
	private static function enqueue( int $turns ): void {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, WPCPM_PLUGIN_URL . 'assets/css/tutor.css', WPCPM_Waiting::register(), WPCPM_VERSION );
		}

		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script( self::HANDLE, WPCPM_PLUGIN_URL . 'assets/js/tutor.js', WPCPM_Waiting::register(), WPCPM_VERSION, true );
		}

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		if ( self::$loaded ) {
			return;
		}

		wp_localize_script(
			self::HANDLE,
			'wpcpmTutor',
			array(
				'endpoint'     => esc_url_raw( rest_url( 'wpcpm/v1/tutor/turn' ) ),
				'sendEndpoint' => esc_url_raw( rest_url( 'wpcpm/v1/handbook/send' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'max'          => (int) WPCPM_Tutor::MESSAGE_MAX,
				'noteMax'      => (int) WPCPM_Student_Questions::NOTE_MAX,
				'turns'        => $turns,
				'strings'      => array(
					'left'         => self::left_template( $turns ),
					'you'          => __( 'You', 'wpcredits-program-manager' ),
					'mentor'       => __( 'AI Mentor', 'wpcredits-program-manager' ),
					'sources'      => __( 'Sources', 'wpcredits-program-manager' ),
					// For screen readers, said once; the eye gets the changing words. Drawn by the script, since the
					// server's own copy of "..." would be texturized to an ellipsis.
					'working'      => __( 'The AI Mentor is thinking...', 'wpcredits-program-manager' ),
					'waiting'      => WPCPM_Waiting::strings(),
					'unsourced'    => __( 'Not from the program\'s guides', 'wpcredits-program-manager' ),
					'failed'       => __( 'That did not work. Try again in a moment.', 'wpcredits-program-manager' ),
					'previewTitle' => __( 'Send this to your mentor', 'wpcredits-program-manager' ),
					'noteLabel'    => __( 'Anything your mentor should know?', 'wpcredits-program-manager' ),
					'submit'       => __( 'Send', 'wpcredits-program-manager' ),
					'cancel'       => __( 'Cancel', 'wpcredits-program-manager' ),
					'sending'      => __( 'Sending', 'wpcredits-program-manager' ),
					'refused'      => WPCPM_Handbook_Assistant::send_sentence( 'refused' ),
				),
			)
		);
	}
}
