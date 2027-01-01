<?php
/**
 * The folds of the page Need help? and AI Mentor of Settings: the counts of seven days, and how answers are made.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What `WPCPM_Help_Settings` shows and nobody changes: how the questions and the AI Mentor's messages of seven days ended,
 * whether the AI provider answers, and what the index of the guides holds, with Rebuild the index.
 */
final class WPCPM_Help_Folds {

	/* ---- How answers are made, round the form of its card ---- */

	/**
	 * Whether a press left something to say in How answers are made, so its card opens.
	 *
	 * @return bool
	 */
	public static function has_news() {
		return is_array( WPCPM_Flash::peek( WPCPM_Handbook::FLASH ) );
	}

	/**
	 * What the head of How answers are made says: who writes the answers, or why nobody does, and the passages.
	 *
	 * @return string
	 */
	public static function answers_said() {
		$provider = WPCPM_Handbook_Answer::provider_label();
		$count    = WPCPM_Guide_Index::count();

		switch ( WPCPM_Handbook_Answer::provider_state() ) {
			case 'ready':
				$who = $provider;
				break;
			case 'not_offered':
				/* translators: %s: the AI provider's name. */
				$who = sprintf( __( '%s does not offer the model', 'wpcredits-program-manager' ), $provider );
				break;
			case 'refused':
				/* translators: %s: the AI provider's name. */
				$who = sprintf( __( '%s refused this site', 'wpcredits-program-manager' ), $provider );
				break;
			case 'unreachable':
				/* translators: %s: the AI provider's name. */
				$who = sprintf( __( '%s is not answering', 'wpcredits-program-manager' ), $provider );
				break;
			default:
				$who = __( 'No AI provider', 'wpcredits-program-manager' );
		}

		if ( 0 === $count ) {
			/* translators: %s: the AI provider's name, or what is wrong with it. */
			return sprintf( __( '%s, the index is empty', 'wpcredits-program-manager' ), $who );
		}

		/* translators: 1: the AI provider's name, or what is wrong with it, 2: a number of passages. */
		return sprintf( _n( '%1$s, %2$s passage', '%1$s, %2$s passages', $count, 'wpcredits-program-manager' ), $who, number_format_i18n( $count ) );
	}

	/**
	 * Over the form: what the last press of Rebuild the index did, then the provider, whether it answers, and the index.
	 */
	public static function render_answers() {
		$flash = WPCPM_Flash::take( WPCPM_Handbook::FLASH );

		if ( is_array( $flash ) && ! empty( $flash['message'] ) ) {
			WPCPM_Settings_Cards::say( isset( $flash['tone'] ) ? (string) $flash['tone'] : 'info', (string) $flash['message'] );
		}

		$state = self::answer_state( WPCPM_Handbook_Answer::provider_state() );
		$who   = WPCPM_Handbook_Answer::provider_label();
		$count = WPCPM_Guide_Index::count();
		$read  = array_filter( array_map( 'intval', array_column( WPCPM_Guide_Index::sources(), 'indexed_at' ) ) );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI and here.
		echo WPCPM_UI::facts(
			array(
				array(
					'label' => __( 'AI provider', 'wpcredits-program-manager' ),
					'html'  => esc_html( '' !== $who ? $who : __( 'None', 'wpcredits-program-manager' ) )
						. sprintf( ', <a href="%1$s">%2$s</a>', esc_url( admin_url( 'options-connectors.php' ) ), '' !== $who ? esc_html__( 'its key is in Settings > Connectors', 'wpcredits-program-manager' ) : esc_html__( 'set one up in Settings > Connectors', 'wpcredits-program-manager' ) ),
				),
				array(
					'label' => __( 'Does it answer?', 'wpcredits-program-manager' ),
					'html'  => $state,
				),
				array(
					'label' => __( 'Passages in the index', 'wpcredits-program-manager' ),
					'value' => array() === $read
						? number_format_i18n( $count )
						/* translators: 1: a number of passages, 2: a date and time. */
						: sprintf( __( '%1$s, the newest read on %2$s', 'wpcredits-program-manager' ), number_format_i18n( $count ), wp_date( self::when(), max( $read ) ) ),
				),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Whether the AI provider answers, in words: here, and in its row of Site checks (`WPCPM_Site_Checks`).
	 *
	 * @param string $state What `WPCPM_Handbook_Answer::provider_state()` said, or `WPCPM_AI_Call::known_state()` where it knew.
	 * @return string Escaped markup: a tag, and what there is to add to it.
	 */
	public static function answer_state( string $state ): string {
		$model  = WPCPM_Handbook_Answer::model();
		$states = array(
			/* translators: %s: the model's name. */
			'ready'       => array( __( 'Yes', 'wpcredits-program-manager' ), 'green', sprintf( __( 'with %s', 'wpcredits-program-manager' ), $model ) ),
			/* translators: %s: the model's name. */
			'not_offered' => array( __( 'No', 'wpcredits-program-manager' ), 'red', sprintf( __( 'it does not offer %s', 'wpcredits-program-manager' ), $model ) ),
			'refused'     => array( __( 'No', 'wpcredits-program-manager' ), 'red', __( 'it refused this site', 'wpcredits-program-manager' ) ),
			'unreachable' => array( __( 'Not right now', 'wpcredits-program-manager' ), 'amber', '' ),
			'not_set_up'  => array( __( 'No', 'wpcredits-program-manager' ), 'red', __( 'none is set up', 'wpcredits-program-manager' ) ),
		);
		$said   = $states[ $state ] ?? $states['not_set_up'];

		return WPCPM_UI::tag( $said[0], $said[1] ) . ( '' !== $said[2] ? ' ' . esc_html( $said[2] ) : '' );
	}

	/**
	 * Under the form: what the index holds, guide by guide and page by page, and Rebuild the index.
	 */
	public static function render_index() {
		$lists = array(
			'guide'    => array(),
			'handbook' => array(),
		);

		foreach ( WPCPM_Guide_Index::sources() as $source ) {
			$kind             = 'handbook' === ( $source['kind'] ?? '' ) ? 'handbook' : 'guide';
			$lists[ $kind ][] = $source;
		}

		$handbook = get_option( WPCPM_Guide_Sources::OPT_HANDBOOK, array() );
		$handbook = is_array( $handbook ) && ! empty( $handbook['synced_at'] ) ? $handbook : array();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI and in the methods.
		self::render_sources( __( 'The guides in the index', 'wpcredits-program-manager' ), $lists['guide'], array() === $lists['guide'] ? __( 'None yet: the guides have not been read.', 'wpcredits-program-manager' ) : '' );
		self::render_sources( __( 'The handbook in the index', 'wpcredits-program-manager' ), $lists['handbook'], self::handbook_said( $handbook ), array() !== $handbook && empty( $handbook['ok'] ), (int) ( $handbook['synced_at'] ?? 0 ) );

		if ( self::rebuilding() ) {
			echo WPCPM_UI::intro( __( 'A rebuild is running now. Open this page again in a few minutes.', 'wpcredits-program-manager' ), '', '', '', 'wpcpm-settings__rebuild' );

			return;
		}

		printf(
			'<form class="wpcpm-settings__rebuild" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"><input type="hidden" name="action" value="%3$s">%4$s%5$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Rebuilding', 'wpcredits-program-manager' ),
			esc_attr( WPCPM_Handbook::ACTION_REBUILD ),
			WPCPM_UI::nonce( WPCPM_Handbook::ACTION_REBUILD, '_wpnonce', false ),
			WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Rebuild the index', 'wpcredits-program-manager' ),
							'kind'  => 'secondary',
						)
					),
				),
				__( 'Reads every guide, the FAQ and the handbook again. The site also does it by itself: a guide or the FAQ when it is saved, the handbook once a day.', 'wpcredits-program-manager' )
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A closed list of what the index holds. When it was read stands over the list, and beside a source only when that one
	 * was read at another time.
	 *
	 * @param string  $title   Its name.
	 * @param array[] $sources Entries of `WPCPM_Guide_Index::sources()`.
	 * @param string  $note    What to say over the list, or ''.
	 * @param bool    $failed  Whether the last reading of all of them failed.
	 * @param int     $said    A time the note gives already, or 0.
	 */
	private static function render_sources( $title, array $sources, $note, $failed = false, $said = 0 ) {
		$wrong = count( array_filter( array_column( $sources, 'error' ) ) );
		$times = array();
		$lines = array();
		$apart = false;
		$tag   = '';

		foreach ( $sources as $source ) {
			if ( empty( $source['error'] ) && ! empty( $source['indexed_at'] ) ) {
				$times[] = (int) $source['indexed_at'];
			}
		}

		$when = self::read_together( $times );

		foreach ( $times as $time ) {
			$apart = $apart || ! self::is_together( $time, $when );
		}

		foreach ( $sources as $source ) {
			$lines[] = self::source_said( $source, $when );
		}

		if ( $wrong > 0 ) {
			/* translators: %s: a number of guides or pages. */
			$tag = WPCPM_UI::tag( sprintf( __( '%s not read', 'wpcredits-program-manager' ), number_format_i18n( $wrong ) ), 'red' );
		} elseif ( $failed ) {
			$tag = WPCPM_UI::tag( __( 'Last reading failed', 'wpcredits-program-manager' ), 'red' );
		}

		if ( $apart ) {
			/* translators: %s: a date and time. */
			$note .= ' ' . sprintf( __( 'Indexed on %s, but for the ones with a date of their own.', 'wpcredits-program-manager' ), wp_date( self::when(), $when ) );
		} elseif ( $when > 0 && ! self::is_together( $when, $said ) ) {
			/* translators: %s: a date and time. */
			$note .= ' ' . sprintf( __( 'Indexed on %s.', 'wpcredits-program-manager' ), wp_date( self::when(), $when ) );
		}

		$note = trim( $note );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI.
		echo WPCPM_UI::inner_open(
			array(
				'title'  => $title,
				/* translators: %s: a number of guides or pages. */
				'second' => array() === $lines ? __( 'None', 'wpcredits-program-manager' ) : sprintf( _n( '%s page', '%s pages', count( $lines ), 'wpcredits-program-manager' ), number_format_i18n( count( $lines ) ) ),
				'tag'    => $tag,
			)
		);

		if ( '' !== $note ) {
			echo WPCPM_UI::intro( $note );
		}

		if ( array() !== $lines ) {
			echo '<ul class="wpcpm-settings__sources"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		}

		echo WPCPM_UI::inner_close();
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The time most of them were read at: one run reads them all, one after the other, so times a few minutes apart are one.
	 *
	 * @param int[] $times When each was read.
	 * @return int The last of the most that were read together, the later ones when there are two such; 0 for none.
	 */
	private static function read_together( array $times ) {
		$most = 0;
		$when = 0;

		sort( $times );

		foreach ( $times as $time ) {
			$with = 0;

			foreach ( $times as $other ) {
				$with += $other <= $time && self::is_together( $other, $time ) ? 1 : 0;
			}

			if ( $with >= $most ) {
				$most = $with;
				$when = $time;
			}
		}

		return $when;
	}

	/**
	 * Whether two times are one reading's.
	 *
	 * @param int $one   A time.
	 * @param int $other Another.
	 * @return bool
	 */
	private static function is_together( $one, $other ) {
		return abs( $one - $other ) <= WPCPM_Guide_Sources::LOCK_TTL;
	}

	/**
	 * What the index holds of one guide or page: its passages, and when they were read unless the list says it, or what
	 * went wrong.
	 *
	 * @param array $source An entry of `WPCPM_Guide_Index::sources()`.
	 * @param int   $when   The time the list says for all.
	 * @return string
	 */
	private static function source_said( array $source, $when ) {
		$title = isset( $source['title'] ) ? (string) $source['title'] : '';

		if ( ! empty( $source['error'] ) ) {
			/* translators: 1: a guide's title, 2: what went wrong when it was indexed. */
			return sprintf( __( '%1$s: not indexed (%2$s)', 'wpcredits-program-manager' ), $title, (string) $source['error'] );
		}

		$passages = isset( $source['passages'] ) ? (int) $source['passages'] : 0;
		$read     = isset( $source['indexed_at'] ) ? (int) $source['indexed_at'] : 0;

		if ( 0 === $read || self::is_together( $read, $when ) ) {
			return sprintf(
				/* translators: 1: a guide's title, 2: its number of passages. */
				_n( '%1$s: %2$d passage', '%1$s: %2$d passages', $passages, 'wpcredits-program-manager' ),
				$title,
				$passages
			);
		}

		return sprintf(
			/* translators: 1: a guide's title, 2: its number of passages, 3: when it was indexed. */
			_n( '%1$s: %2$d passage, indexed %3$s', '%1$s: %2$d passages, indexed %3$s', $passages, 'wpcredits-program-manager' ),
			$title,
			$passages,
			wp_date( self::when(), $read )
		);
	}

	/**
	 * The handbook's own line: when it was last read, and how that went.
	 *
	 * @param array $handbook What its last reading left (`WPCPM_Guide_Sources::OPT_HANDBOOK`), empty when there was none.
	 * @return string
	 */
	private static function handbook_said( array $handbook ) {
		if ( array() === $handbook ) {
			return __( 'The handbook has not been read yet.', 'wpcredits-program-manager' );
		}

		$when = wp_date( self::when(), (int) $handbook['synced_at'] );

		if ( ! empty( $handbook['ok'] ) ) {
			/* translators: 1: when the handbook last synced, 2: the number of its pages. */
			$line = sprintf( _n( 'The handbook last synced %1$s: %2$d page.', 'The handbook last synced %1$s: %2$d pages.', (int) $handbook['pages'], 'wpcredits-program-manager' ), $when, (int) $handbook['pages'] );
		} else {
			/* translators: 1: when the handbook last tried to sync, 2: what went wrong. */
			$line = sprintf( __( 'The handbook last tried to sync %1$s and failed: %2$s', 'wpcredits-program-manager' ), $when, isset( $handbook['error'] ) ? (string) $handbook['error'] : '' );
		}

		// Pages the handbook sent without an address, a modified time or text: kept as the index held them.
		$malformed = ! empty( $handbook['malformed'] ) ? (int) $handbook['malformed'] : 0;

		return $malformed > 0
			? $line . ' ' . sprintf(
				/* translators: %d: how many of the handbook's pages came without their address, modified time or text. */
				_n( '%d of its pages came incomplete and was kept as the index held it.', '%d of its pages came incomplete and were kept as the index held them.', $malformed, 'wpcredits-program-manager' ),
				$malformed
			)
			: $line;
	}

	/**
	 * The site's format of a date and a time.
	 *
	 * @return string
	 */
	private static function when() {
		return trim( (string) get_option( 'date_format', 'j F Y' ) . ' ' . (string) get_option( 'time_format', 'H:i' ) );
	}

	/**
	 * Whether the index is being rebuilt, by a press or by the site's own schedule.
	 *
	 * @return bool
	 */
	public static function rebuilding() {
		return WPCPM_Lock::until( WPCPM_Guide_Sources::LOCK ) > time();
	}

	/* ---- The counts of seven days ---- */

	/**
	 * How a question can end, in words.
	 *
	 * @return array<string, string> Each of `WPCPM_Handbook_Answer::OUTCOMES`, in its order.
	 */
	public static function question_ends() {
		return array(
			'answered'   => __( 'Answered', 'wpcredits-program-manager' ),
			'unsourced'  => __( 'Answered without a source', 'wpcredits-program-manager' ),
			'nothing'    => __( 'Nothing found in the guides', 'wpcredits-program-manager' ),
			'failed'     => __( 'Failed after it was sent', 'wpcredits-program-manager' ),
			'not_sent'   => __( 'Failed before it was sent', 'wpcredits-program-manager' ),
			'hour'       => __( 'Past the hourly limit', 'wpcredits-program-manager' ),
			'person_day' => __( 'Past a person\'s daily limit', 'wpcredits-program-manager' ),
			'site_day'   => __( 'Past the site\'s daily limit', 'wpcredits-program-manager' ),
			'busy'       => __( 'Asked while another was being answered', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * How a message to the AI Mentor can end, in words.
	 *
	 * @return array<string, string> Each of `WPCPM_Tutor::OUTCOMES`, in its order.
	 */
	public static function message_ends() {
		return array(
			'answered'    => __( 'Answered', 'wpcredits-program-manager' ),
			'unsourced'   => __( 'Answered without a source', 'wpcredits-program-manager' ),
			'fallback'    => __( 'Ran out of time or calls', 'wpcredits-program-manager' ),
			'failed'      => __( 'A model call failed', 'wpcredits-program-manager' ),
			'busy'        => __( 'Sent while another was being answered', 'wpcredits-program-manager' ),
			'student_day' => __( 'Past a student\'s daily limit', 'wpcredits-program-manager' ),
			'site_day'    => __( 'Past the site\'s daily limit', 'wpcredits-program-manager' ),
			'given_back'  => __( 'Place given back', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Draw the questions of seven days.
	 *
	 * @param string $id The fold's anchor.
	 */
	public static function render_questions( $id ) {
		$counts = WPCPM_Handbook_Answer::counts( 7 );
		$total  = self::total( $counts, array_keys( self::question_ends() ) );

		self::render_counts(
			$id,
			array(
				'title'  => __( 'Need help? questions in the last 7 days', 'wpcredits-program-manager' ),
				'note'   => __( 'How each question ended, by UTC day. These counts hold no question or answer.', 'wpcredits-program-manager' ),
				'none'   => __( 'Nobody asked a question in the last 7 days.', 'wpcredits-program-manager' ),
				'all'    => __( 'All questions', 'wpcredits-program-manager' ),
				/* translators: %s: a number of questions. */
				'phrase' => sprintf( _n( '%s question', '%s questions', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) ),
				'failed' => self::total( $counts, array( 'failed', 'not_sent' ) ),
				'total'  => $total,
				'counts' => $counts,
				'ends'   => self::question_ends(),
				'twice'  => '',
			)
		);
	}

	/**
	 * Draw the messages to the AI Mentor of seven days. A place given back is counted under how its message ended too, so it
	 * is no part of the total.
	 *
	 * @param string $id The fold's anchor.
	 */
	public static function render_messages( $id ) {
		$counts = WPCPM_Tutor::counts( 7 );
		$total  = self::total( $counts, array_diff( array_keys( self::message_ends() ), array( 'given_back' ) ) );

		self::render_counts(
			$id,
			array(
				'title'  => __( 'AI Mentor messages in the last 7 days', 'wpcredits-program-manager' ),
				'note'   => __( 'How each message ended, by UTC day. When the model could not answer, the student got the matching parts of the guides. These counts hold no message or reply.', 'wpcredits-program-manager' ),
				'none'   => __( 'Nobody sent the AI Mentor a message in the last 7 days.', 'wpcredits-program-manager' ),
				'all'    => __( 'All messages', 'wpcredits-program-manager' ),
				/* translators: %s: a number of messages. */
				'phrase' => sprintf( _n( '%s message', '%s messages', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) ),
				'failed' => self::total( $counts, array( 'fallback', 'failed' ) ),
				'total'  => $total,
				'counts' => $counts,
				'ends'   => self::message_ends(),
				'twice'  => 'given_back',
			)
		);
	}

	/**
	 * How many ended in some of the ways, over every day.
	 *
	 * @param array    $counts Day => way => how many.
	 * @param string[] $ways   The ways added up.
	 * @return int
	 */
	private static function total( array $counts, array $ways ) {
		$total = 0;

		foreach ( $counts as $day ) {
			$total += array_sum( array_intersect_key( $day, array_flip( $ways ) ) );
		}

		return (int) $total;
	}

	/**
	 * A fold of counts: the total and the failures in its head; under it a row for each way that happened, a column for each
	 * day, oldest first, and the rows' sum. The ways that did not happen are named in a line.
	 *
	 * @param string $id   The fold's anchor.
	 * @param array  $what title, note, none, all (the last row's name), phrase and total (how many, in words and as a number), failed,
	 *                      counts (day => way => how many), ends (way => its words) and twice (a way counted under another too, or '').
	 */
	private static function render_counts( $id, array $what ) {
		/* translators: 1: a number of questions or messages, as "41 questions", 2: how many of them failed. */
		$phrase = $what['failed'] > 0 ? sprintf( __( '%1$s, %2$s failed', 'wpcredits-program-manager' ), $what['phrase'], number_format_i18n( $what['failed'] ) ) : sprintf( __( '%s, none failed', 'wpcredits-program-manager' ), $what['phrase'] );

		self::open( $id, $what['title'], 0 === $what['total'] ? __( 'None', 'wpcredits-program-manager' ) : $phrase );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI and here.
		if ( 0 === $what['total'] ) {
			echo WPCPM_UI::intro( $what['none'] );
			self::close();

			return;
		}

		$columns = array(
			array(
				'label'  => __( 'How it ended', 'wpcredits-program-manager' ),
				'header' => 'row',
			),
		);

		foreach ( array_keys( $what['counts'] ) as $day ) {
			$columns[] = array(
				'label' => wp_date( 'j M', (int) strtotime( $day . ' 00:00:00 UTC' ), new DateTimeZone( 'UTC' ) ),
				'kind'  => 'num',
			);
		}

		$columns[] = array(
			'label' => __( '7 days', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);

		$once  = array_diff_key( $what['ends'], array( $what['twice'] => '' ) );
		$never = array();

		echo WPCPM_UI::intro( $what['note'], 'muted' );
		echo WPCPM_UI::table_open(
			$columns,
			array(
				'labelledby' => $id . '-title',
				'wide'       => true,
			)
		);

		foreach ( $once as $way => $words ) {
			if ( 0 === self::total( $what['counts'], array( $way ) ) ) {
				$never[] = $words;

				continue;
			}

			self::count_row( $columns, esc_html( $words ), $what['counts'], array( $way ) );
		}

		self::count_row( $columns, '<strong>' . esc_html( $what['all'] ) . '</strong>', $what['counts'], array_keys( $once ) );

		if ( '' !== $what['twice'] && self::total( $what['counts'], array( $what['twice'] ) ) > 0 ) {
			self::count_row( $columns, esc_html( $what['ends'][ $what['twice'] ] ) . WPCPM_UI::cell_sub( __( 'counted above too', 'wpcredits-program-manager' ) ), $what['counts'], array( $what['twice'] ) );
		}

		echo WPCPM_UI::table_close();

		if ( array() !== $never ) {
			/* translators: %s: the ways a question or a message can end, separated by commas. */
			echo WPCPM_UI::intro( sprintf( __( 'None ended these ways: %s.', 'wpcredits-program-manager' ), implode( ', ', $never ) ), 'muted' );
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		self::close();
	}

	/**
	 * One row of a table of counts.
	 *
	 * @param array[]  $columns The table's columns.
	 * @param string   $name    The row's name, escaped.
	 * @param array    $counts  Day => way => how many.
	 * @param string[] $ways    The ways the row counts.
	 */
	private static function count_row( array $columns, $name, array $counts, array $ways ) {
		$cells = array( $name );

		foreach ( $counts as $day ) {
			$cells[] = esc_html( number_format_i18n( self::total( array( $day ), $ways ) ) );
		}

		$cells[] = esc_html( number_format_i18n( self::total( $counts, $ways ) ) );

		echo WPCPM_UI::row_open() . implode( '', array_map( array( 'WPCPM_UI', 'cell' ), $columns, $cells ) ) . WPCPM_UI::row_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in WPCPM_UI.
	}

	/**
	 * Open a fold that holds no setting.
	 *
	 * @param string $id     Its anchor.
	 * @param string $title  Its name.
	 * @param string $phrase What its head says it holds.
	 * @param bool   $open   Whether it starts open.
	 */
	public static function open( $id, $title, $phrase = '', $open = false ) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::card_open().
		echo WPCPM_UI::card_open(
			array(
				'id'     => $id,
				'title'  => $title,
				'names'  => 'wpcpm-settings__fold',
				'folds'  => true,
				'phrase' => $phrase,
				'open'   => $open,
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Close it.
	 */
	public static function close() {
		echo WPCPM_UI::card_close( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}
}
