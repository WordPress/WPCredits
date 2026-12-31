<?php
/**
 * The Track Builder's History screen: what publishing would change, every save against the one
 * before it, and the publish log (the design's decision 28).
 *
 * @package WPCredits_Program_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws what `WPCPM_Track_Builder::history()` read, and asks nothing of the store itself.
 *
 * Three parts, in the order a person wants them (the design's section 5): the published copy
 * against the draft, which is the question before pressing Publish; the revisions, newest first,
 * each as the question-level diff against the one before; and the publish log. A diff prints in
 * the words the question screen and the track form use for the same properties, so a line here
 * reads as the row it points at. Where the site caps how many saves it keeps, the saves part says
 * so and stops calling its oldest entry the creation (the final review of T3b).
 */
final class WPCPM_Track_History_Screen {

	/**
	 * The screen.
	 *
	 * @param array $args `track`, `label`, `pending` (the published copy against the draft, or
	 *                    null when nothing was published), `revisions` (each `at`, `by`, a `diff`
	 *                    or a `created` count, and `pruned`), `more` (whether older saves exist
	 *                    than are shown), `cap` (how many saves this site keeps, -1 for no cap),
	 *                    `pruned` (whether the oldest shown may be a survivor of the site's
	 *                    pruning), `log` (newest first), `items` (checklist item => its label, for
	 *                    the log's ticks), and the screen's `url`.
	 */
	public static function render( array $args ) {
		$track     = isset( $args['track'] ) ? (int) $args['track'] : 0;
		$label     = isset( $args['label'] ) ? (string) $args['label'] : '';
		$pending   = isset( $args['pending'] ) && is_array( $args['pending'] ) ? $args['pending'] : null;
		$revisions = isset( $args['revisions'] ) && is_array( $args['revisions'] ) ? $args['revisions'] : array();
		$cap       = isset( $args['cap'] ) ? (int) $args['cap'] : -1;
		$log       = isset( $args['log'] ) && is_array( $args['log'] ) ? $args['log'] : array();
		$items     = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
		$url       = isset( $args['url'] ) ? (string) $args['url'] : '';

		echo '<h2>';
		printf(
			/* translators: %s: the track's name. */
			esc_html__( 'History of %s', 'wpcredits-program-manager' ),
			esc_html( $label )
		);
		echo '</h2>';

		if ( '' !== $url ) {
			printf(
				'<p><a href="%1$s">%2$s</a> <a href="%3$s">%4$s</a></p>',
				esc_url( add_query_arg( 'wpcpm_track', $track, $url ) ),
				esc_html__( 'Back to the track', 'wpcredits-program-manager' ),
				esc_url( $url ),
				esc_html__( 'Back to every track', 'wpcredits-program-manager' )
			);
		}

		self::render_pending( $pending );
		self::render_revisions( $revisions, ! empty( $args['more'] ), ! empty( $args['pruned'] ), $cap );
		self::render_log( $log, $items );
	}

	/**
	 * The published copy against the draft: the question a person has before pressing Publish.
	 *
	 * @param array|null $pending The diff, or null when the track was never published.
	 */
	private static function render_pending( $pending ) {
		echo '<h3>' . esc_html__( 'What publishing would change', 'wpcredits-program-manager' ) . '</h3>';

		$sentence = self::pending_sentence( $pending );

		if ( '' !== $sentence ) {
			echo '<p>' . esc_html( $sentence ) . '</p>';

			return;
		}

		self::render_diff( $pending );
	}

	/**
	 * What stands in the place of a list of changes when there is none to give.
	 *
	 * @param array|null $pending The diff, or null when the track was never published.
	 * @return string '' when the diff has changes to list.
	 */
	public static function pending_sentence( $pending ) {
		if ( null === $pending ) {
			return __( 'This track has never been published, so there is no published copy to compare the draft with.', 'wpcredits-program-manager' );
		}

		return empty( $pending['same'] ) ? '' : __( 'The published copy is the same as the draft: publishing would change nothing.', 'wpcredits-program-manager' );
	}

	/**
	 * Every save, newest first, each against the one before it.
	 *
	 * @param array[] $revisions Each `at`, `by`, a `diff` or a `created` count, and `pruned`.
	 * @param bool    $more      Whether older saves exist than are shown.
	 * @param bool    $pruned    Whether the list stands at the site's cap, so the oldest entry may
	 *                           be a survivor of the site's pruning rather than the creation.
	 * @param int     $cap       How many saves this site keeps, -1 when nothing caps them.
	 */
	private static function render_revisions( array $revisions, $more, $pruned, $cap ) {
		echo '<h3>' . esc_html__( 'Saves', 'wpcredits-program-manager' ) . '</h3>';

		if ( array() === $revisions ) {
			echo '<p>' . esc_html( self::no_saves_sentence() ) . '</p>';

			return;
		}

		echo '<ol class="wpcpm-history">';

		foreach ( $revisions as $revision ) {
			echo '<li class="wpcpm-history__revision">';
			echo '<p class="wpcpm-history__meta">' . esc_html( WPCPM_Track_Builder_Screen::when_and_who( isset( $revision['at'] ) ? (int) $revision['at'] : 0, isset( $revision['by'] ) ? (int) $revision['by'] : 0 ) ) . '</p>';

			$sentence = self::save_sentence( $revision );

			if ( '' === $sentence ) {
				self::render_diff( $revision['diff'] );
			} else {
				echo '<p>' . esc_html( $sentence ) . '</p>';
			}

			echo '</li>';
		}

		echo '</ol>';

		foreach ( self::kept_sentences( count( $revisions ), $more, $pruned, $cap ) as $sentence ) {
			echo '<p>' . esc_html( $sentence ) . '</p>';
		}
	}

	/**
	 * Why a track has no saves to show.
	 *
	 * @return string
	 */
	public static function no_saves_sentence() {
		// WordPress keeps a copy of each save only while revisions are on (`WP_POST_REVISIONS`),
		// and the store cannot make one where the site refuses them.
		return __( 'No saves have been kept for this track. WordPress keeps a copy of each save only while revisions are on.', 'wpcredits-program-manager' );
	}

	/**
	 * What a save says of itself when it has no changes to list.
	 *
	 * @param array $revision `diff` or a `created` count, and `pruned`.
	 * @return string '' when its diff has changes to list.
	 */
	public static function save_sentence( array $revision ) {
		if ( isset( $revision['created'] ) ) {
			$count = (int) $revision['created'];

			if ( ! empty( $revision['pruned'] ) ) {
				// The list stands at the site's cap, so what this save has no predecessor for
				// is the pruning, not the creation. Both sentences are one string: a translator
				// needs the whole thought to order it.
				return sprintf(
					/* translators: %d: how many questions the track had at the oldest save kept. */
					_n( 'The oldest save kept, with %d question. The saves before it were not kept.', 'The oldest save kept, with %d questions. The saves before it were not kept.', $count, 'wpcredits-program-manager' ),
					$count
				);
			}

			return sprintf(
				/* translators: %d: how many questions the track started with. */
				_n( 'Created, with %d question.', 'Created, with %d questions.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		if ( ! isset( $revision['diff'] ) || ! is_array( $revision['diff'] ) ) {
			return __( 'This save kept no definition.', 'wpcredits-program-manager' );
		}

		return empty( $revision['diff']['same'] ) ? '' : __( 'Nothing in the definition changed.', 'wpcredits-program-manager' );
	}

	/**
	 * What is said under the saves: how many this site keeps, and that older ones exist.
	 *
	 * @param int  $shown  How many saves are shown.
	 * @param bool $more   Whether older saves exist than are shown.
	 * @param bool $pruned Whether the list stands at the site's cap.
	 * @param int  $cap    How many saves this site keeps, -1 when nothing caps them.
	 * @return string[]
	 */
	public static function kept_sentences( $shown, $more, $pruned, $cap ) {
		$sentences = array();

		if ( $pruned ) {
			// Why the oldest entry is not the creation, said once under the list rather than on
			// every row: the cap is the site's, not the track's.
			$sentences[] = sprintf(
				/* translators: %d: how many saves of a track this site keeps. */
				__( 'This site keeps the last %d saves of a track; earlier ones were discarded.', 'wpcredits-program-manager' ),
				(int) $cap
			);
		}

		if ( $more ) {
			$sentences[] = sprintf(
				/* translators: %d: how many saves are shown. */
				__( 'Older saves exist; the last %d are shown.', 'wpcredits-program-manager' ),
				(int) $shown
			);
		}

		return $sentences;
	}

	/**
	 * The publish log, newest first: every entry the store keeps, with who and when.
	 *
	 * @param array[] $log   The entries.
	 * @param array   $items Checklist item => its label, for the ticks.
	 */
	private static function render_log( array $log, array $items ) {
		echo '<h3>' . esc_html__( 'Publish log', 'wpcredits-program-manager' ) . '</h3>';

		if ( array() === $log ) {
			echo '<p>' . esc_html( self::no_log_sentence() ) . '</p>';

			return;
		}

		echo '<ul class="wpcpm-history__log">';

		foreach ( $log as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			echo '<li>' . esc_html(
				sprintf(
					/* translators: 1: what happened, 2: a date and time, then who did it. */
					__( '%1$s, %2$s', 'wpcredits-program-manager' ),
					self::what( $entry, $items ),
					WPCPM_Track_Builder_Screen::when_and_who( isset( $entry['at'] ) ? (int) $entry['at'] : 0, isset( $entry['by'] ) ? (int) $entry['by'] : 0 )
				)
			) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * What stands in the place of an empty log.
	 *
	 * @return string
	 */
	public static function no_log_sentence() {
		return __( 'Nothing yet: the log starts when the track is first published.', 'wpcredits-program-manager' );
	}

	/**
	 * One diff, as lines: the track's own properties, then the columns added, removed and moved,
	 * then each question whose properties changed, named as the question screen names them.
	 *
	 * @param array $diff What `WPCPM_Track_Diff::between()` answered.
	 */
	private static function render_diff( array $diff ) {
		echo '<ul class="wpcpm-history__diff"><li>' . implode( '</li><li>', self::diff_lines( $diff ) ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each line is escaped in diff_lines().
	}

	/**
	 * The lines of a diff that has changes to list.
	 *
	 * @param array $diff What `WPCPM_Track_Diff::between()` answered.
	 * @return string[] Escaped markup, one for each line.
	 */
	public static function diff_lines( array $diff ) {
		$lines = array();

		if ( ! empty( $diff['track'] ) ) {
			$lines[] = esc_html(
				sprintf(
					/* translators: %s: the track properties that changed, in the track form's words. */
					__( 'Track: %s', 'wpcredits-program-manager' ),
					implode( ', ', self::named( (array) $diff['track'], WPCPM_Track_Builder_Screen::track_labels() ) )
				)
			);
		}

		foreach ( array(
			'added'   => __( 'Added:', 'wpcredits-program-manager' ),
			'removed' => __( 'Removed:', 'wpcredits-program-manager' ),
			'moved'   => __( 'Moved:', 'wpcredits-program-manager' ),
		) as $part => $heading ) {
			if ( ! empty( $diff[ $part ] ) ) {
				$lines[] = esc_html( $heading ) . ' ' . implode( ', ', array_map( array( __CLASS__, 'column' ), (array) $diff[ $part ] ) );
			}
		}

		if ( ! empty( $diff['changed'] ) && is_array( $diff['changed'] ) ) {
			$labels = WPCPM_Track_Editor_Screen::property_labels();

			foreach ( $diff['changed'] as $column => $properties ) {
				$lines[] = self::column( $column ) . ': ' . esc_html( implode( ', ', self::named( (array) $properties, $labels ) ) );
			}
		}

		return $lines;
	}

	/**
	 * The questions that would stand under another heading, or count towards another "one answer is enough", as lines: one
	 * for each heading they come from and go to.
	 *
	 * @param array[]  $changes What `WPCPM_Track_Headings::between()` answered.
	 * @param string[] $names   What each question is called, as `WPCPM_Track_Changes::names()` gives them.
	 * @return string[] Escaped markup, one or two for each change.
	 */
	public static function heading_lines( array $changes, array $names ): array {
		$lines = array();

		foreach ( $changes as $change ) {
			$questions = implode( ', ', array_intersect_key( $names, array_flip( $change['columns'] ) ) );

			foreach ( 'one' === $change['what'] ? self::one_answer_words( $change['was'], $change['is'] ) : array( self::heading_words( $change['was'], $change['is'] ) ) as $words ) {
				$lines[] = esc_html( $words . ' ' . $questions );
			}
		}

		return $lines;
	}

	/**
	 * From which heading to which.
	 *
	 * @param string $was The words of the heading before, '' for none.
	 * @param string $is  The words of the one after, '' for none.
	 * @return string
	 */
	private static function heading_words( string $was, string $is ): string {
		if ( '' === $was ) {
			/* translators: %s: a heading. A list of questions follows. */
			return sprintf( __( 'Under "%s" instead of no heading:', 'wpcredits-program-manager' ), $is );
		}

		if ( '' === $is ) {
			/* translators: %s: a heading. A list of questions follows. */
			return sprintf( __( 'Under no heading instead of "%s":', 'wpcredits-program-manager' ), $was );
		}

		if ( $was === $is ) {
			/* translators: %s: the words of two headings of one track. A list of questions follows. */
			return sprintf( __( 'Under another "%s":', 'wpcredits-program-manager' ), $is );
		}

		/* translators: 1: the heading the questions would stand under, 2: the heading they stand under now. A list of questions follows. */
		return sprintf( __( 'Under "%1$s" instead of "%2$s":', 'wpcredits-program-manager' ), $is, $was );
	}

	/**
	 * Under which heading one answer is enough now, and under which it was.
	 *
	 * @param string $was The words of the heading before, '' when every question under it was asked for.
	 * @param string $is  The words of the one after, '' when every question under it is.
	 * @return string[]
	 */
	private static function one_answer_words( string $was, string $is ): array {
		$words = array();

		if ( '' !== $is ) {
			/* translators: %s: a heading. A list of questions follows. */
			$words[] = sprintf( __( 'Counts where one answer is enough, under "%s":', 'wpcredits-program-manager' ), $is );
		}

		if ( '' !== $was ) {
			/* translators: %s: a heading. A list of questions follows. */
			$words[] = sprintf( __( 'No longer counts where one answer is enough, under "%s":', 'wpcredits-program-manager' ), $was );
		}

		return $words;
	}

	/**
	 * A column's name in a code element of its own.
	 *
	 * @param string $column The column.
	 * @return string Escaped markup.
	 */
	private static function column( $column ) {
		return '<code>' . esc_html( (string) $column ) . '</code>';
	}

	/**
	 * Properties in the words a screen uses for them; one no screen names prints as itself.
	 *
	 * @param string[] $properties The properties.
	 * @param string[] $labels     Property => its label.
	 * @return string[]
	 */
	private static function named( array $properties, array $labels ) {
		$named = array();

		foreach ( $properties as $property ) {
			$property = (string) $property;
			$named[]  = isset( $labels[ $property ] ) ? (string) $labels[ $property ] : $property;
		}

		return $named;
	}

	/**
	 * What a log entry says happened.
	 *
	 * @param array $entry The entry: `did`, and `detail` when the store kept one.
	 * @param array $items Checklist item => its label.
	 * @return string
	 */
	public static function what( array $entry, array $items ) {
		$did   = isset( $entry['did'] ) ? (string) $entry['did'] : '';
		$words = array(
			'publish'           => __( 'Published', 'wpcredits-program-manager' ),
			'unpublish'         => __( 'Unpublished', 'wpcredits-program-manager' ),
			'choice_every'      => __( 'Changed who can choose this track: students at every school', 'wpcredits-program-manager' ),
			'choice_ticked'     => __( 'Changed who can choose this track: only students at schools that have it ticked', 'wpcredits-program-manager' ),
			// Never what it asks for, nor anything of the code.
			'certificate'       => __( 'Changed what a student has to do for the certificate', 'wpcredits-program-manager' ),
			'certificate_off'   => __( 'Removed the certificate', 'wpcredits-program-manager' ),
			'code_set'          => __( 'Set the certificate code', 'wpcredits-program-manager' ),
			'code_replaced'     => __( 'Replaced the certificate code', 'wpcredits-program-manager' ),
			'code_removed'      => __( 'Removed the certificate code', 'wpcredits-program-manager' ),
			'code_shown'        => __( 'Showed the code to students who had done what the certificate asks', 'wpcredits-program-manager' ),
			// Nothing writes these two now: the switch between a track's hand-written form and its
			// definition went with the forms. The logs a site holds keep them, the four original
			// tracks' switch of 22 September 2026 among them, so History still names them rather
			// than printing the code.
			'switch_definition' => __( 'Switched to run from its definition', 'wpcredits-program-manager' ),
			'switch_builtin'    => __( 'Switched back to its hand-written form', 'wpcredits-program-manager' ),
		);

		if ( isset( $words[ $did ] ) ) {
			return $words[ $did ];
		}

		if ( 'columns' === $did ) {
			$columns = isset( $entry['detail']['columns'] ) ? array_map( 'strval', (array) $entry['detail']['columns'] ) : array();

			return sprintf(
				class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
					/* translators: %s: the columns created, comma-separated. */
					? __( 'Created the columns: %s', 'wpcredits-program-manager' )
					/* translators: %s: the columns created, comma-separated. */
					: __( 'Created in Airtable: %s', 'wpcredits-program-manager' ),
				implode( ', ', $columns )
			);
		}

		foreach ( array(
			/* translators: %s: a checklist item. */
			'tick-'   => __( 'Ticked "%s"', 'wpcredits-program-manager' ),
			/* translators: %s: a checklist item. */
			'untick-' => __( 'Unticked "%s"', 'wpcredits-program-manager' ),
		) as $prefix => $pattern ) {
			if ( 0 === strpos( $did, $prefix ) ) {
				$item = substr( $did, strlen( $prefix ) );

				return sprintf( $pattern, isset( $items[ $item ] ) ? (string) $items[ $item ] : $item );
			}
		}

		return $did;
	}
}
