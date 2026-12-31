<?php
/**
 * Tools - the Track Builder screen's markup.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the Track Builder's list.
 *
 * Separated from the tool for the reason the Student Duplicate Finder's screen is: the tool
 * answers presses and the screen prints, so a change to the wording never touches a handler.
 * Everything printed here arrives ready in the row (`WPCPM_Track_Builder::rows()`), so this class
 * asks nothing of the store and nothing of Airtable.
 */
final class WPCPM_Track_Builder_Screen {

	/**
	 * The list of tracks.
	 *
	 * @param array $args `rows` from `WPCPM_Track_Builder::rows()`, the screen's `url` for the Edit
	 *                    links, and the `flash` the last press left.
	 */
	public static function render_list( array $args ) {
		$rows  = isset( $args['rows'] ) && is_array( $args['rows'] ) ? $args['rows'] : array();
		$url   = isset( $args['url'] ) ? (string) $args['url'] : '';
		$flash = isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array();

		self::render_notice( $flash );

		// Above the table, and there with no tracks at all: New track is the way in that needs
		// nothing to copy (the design's section 5).
		if ( '' !== $url ) {
			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url( add_query_arg( 'wpcpm_new', 1, $url ) ),
				esc_html__( 'New track', 'wpcredits-program-manager' )
			);
		}

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No tracks yet. The four the program runs today appear here the next time this site loads a page.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		echo '<table class="widefat striped wpcpm-tracks"><thead><tr>';

		foreach ( array(
			__( 'Track', 'wpcredits-program-manager' ),
			__( 'Status', 'wpcredits-program-manager' ),
			__( 'State', 'wpcredits-program-manager' ),
			__( 'Students', 'wpcredits-program-manager' ),
			__( 'Last published', 'wpcredits-program-manager' ),
			__( 'Actions', 'wpcredits-program-manager' ),
		) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}

		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			self::render_row( $row, $url );
		}

		echo '</tbody></table>';
	}

	/**
	 * One track.
	 *
	 * @param array  $row One row from `WPCPM_Track_Builder::rows()`.
	 * @param string $url The screen's URL, for the Edit link.
	 */
	private static function render_row( array $row, $url ) {
		$skipped = isset( $row['skipped'] ) ? (array) $row['skipped'] : array();
		$classes = 'wpcpm-tracks__row' . ( empty( $skipped ) ? '' : ' wpcpm-tracks__row--skipped' ) . ( empty( $row['unlisted'] ) ? '' : ' wpcpm-tracks__row--unlisted' );

		printf( '<tr class="%s">', esc_attr( $classes ) );

		printf( '<td><strong>%s</strong>', esc_html( (string) $row['label'] ) );
		self::render_course( $row );
		self::render_partners( $row );
		echo '</td>';

		printf( '<td>%s<br /><code class="wpcpm-tracks__key">%s</code></td>', esc_html( (string) $row['status'] ), esc_html( (string) $row['key'] ) );

		printf( '<td>%s', esc_html( self::state_label( (string) $row['state'] ) ) );
		self::render_skipped( $skipped );
		self::render_unlisted( $row );
		echo '</td>';

		printf( '<td>%s</td>', esc_html( number_format_i18n( (int) $row['students'] ) ) );
		printf( '<td>%s</td>', esc_html( self::published_line( $row ) ) );

		echo '<td class="wpcpm-list__actions">';
		self::render_actions( $row, $url );
		echo '</td></tr>';
	}

	/**
	 * The buttons a row offers.
	 *
	 * @param array  $row One row.
	 * @param string $url The screen's URL.
	 */
	private static function render_actions( array $row, $url ) {
		// Four links into this screen, on every row: Preview draws any track's draft as its students
		// would see it; History is the published copy against the draft, every save against the one
		// before, and the publish log (decision 28).
		if ( '' !== $url ) {
			foreach ( array(
				'wpcpm_track'     => __( 'Edit', 'wpcredits-program-manager' ),
				'wpcpm_duplicate' => __( 'Duplicate', 'wpcredits-program-manager' ),
				'wpcpm_preview'   => __( 'Preview', 'wpcredits-program-manager' ),
				'wpcpm_history'   => __( 'History', 'wpcredits-program-manager' ),
			) as $arg => $words ) {
				printf(
					'<a href="%1$s">%2$s</a> ',
					esc_url( add_query_arg( $arg, (int) $row['id'], $url ) ),
					esc_html( $words )
				);
			}
		}

		// Publishing is a screen of its own: it has a preflight to read, a checklist to work
		// through and, when a column is missing, a list to take to Airtable. A trashed track is
		// not offered it, because the store refuses to publish out of the trash.
		if ( '' !== $url && 'trash' !== $row['state'] ) {
			printf(
				'<a href="%1$s">%2$s</a> ',
				esc_url( add_query_arg( 'wpcpm_publish', (int) $row['id'], $url ) ),
				esc_html( self::publish_link_label( $row ) )
			);
		}

		// Delete is offered where the store's `delete()` deletes: on a track not in publish status
		// that was never published (decision 25). Every other track is the record of what was
		// created in the base, one of the four original tracks among them (the design's decision
		// 38), and the store refuses it, so the button is not drawn where it could only fail. A
		// draft holding one of the four original tracks' statuses that was never published is
		// offered it like any draft, since the store deletes it: beside a published original it is
		// a stray that holds up that track's Save and Publish (TRACKS-1). `published` and `changed`
		// are the states of a track in publish status (`WPCPM_Track_Store::state()`), whatever its
		// log says.
		$published = in_array( (string) $row['state'], array( 'published', 'changed' ), true ) || ! empty( $row['ever_published'] );

		if ( ! $published ) {
			self::render_delete( (int) $row['id'], (string) $row['label'] );
		}
	}

	/**
	 * Publish on a draft, or Publishing once the track is live.
	 *
	 * @param array $row One row.
	 * @return string
	 */
	private static function publish_link_label( array $row ) {
		return 'draft' === (string) $row['state']
			? __( 'Publish', 'wpcredits-program-manager' )
			: __( 'Publishing', 'wpcredits-program-manager' );
	}

	/**
	 * Delete, behind a confirmation that names the track (decision 25).
	 *
	 * @param int    $track The track.
	 * @param string $label Its name.
	 */
	private static function render_delete( $track, $label ) {
		printf(
			'<form method="post" action="%1$s" class="wpcpm-tracks__delete" data-wpcpm-confirm="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::delete_question( (string) $label ) )
		);
		wp_nonce_field( WPCPM_Track_Editor::ACTION_DELETE );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Track_Editor::ACTION_DELETE ) . '" />';
		printf( '<input type="hidden" name="track" value="%d" />', (int) $track );
		printf( '<button type="submit" class="button button-link-delete">%s</button>', esc_html__( 'Delete', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * What Delete asks before it deletes a track that was never published.
	 *
	 * @param string $label The track's name.
	 * @return string
	 */
	public static function delete_question( string $label ): string {
		return self::site_mode()
			? sprintf(
				/* translators: %s: the track's name. */
				__( 'Delete %s? It was never published, so nothing on the live site refers to it. This cannot be undone.', 'wpcredits-program-manager' ),
				$label
			)
			: sprintf(
				/* translators: %s: the track's name. */
				__( 'Delete %s? It was never published, so nothing in Airtable or on the live site refers to it. This cannot be undone.', 'wpcredits-program-manager' ),
				$label
			);
	}

	/**
	 * The publish screen: what would happen, what a person has to do, and the button.
	 *
	 * @param array $args `track`, `label`, `state`, `reserved` (whether the track holds one of the
	 *                    four original tracks' statuses), `preflight`, `checklist`, `can_make`
	 *                    (whether a schema token is configured), the screen's `url` and the `flash`,
	 *                    and the saved definition's `key`, which the commands site mode names take.
	 */
	public static function render_publish( array $args ) {
		$track     = isset( $args['track'] ) ? (int) $args['track'] : 0;
		$label     = isset( $args['label'] ) ? (string) $args['label'] : '';
		$state     = isset( $args['state'] ) ? (string) $args['state'] : '';
		$flight    = isset( $args['preflight'] ) && is_array( $args['preflight'] ) ? $args['preflight'] : array();
		$checklist = isset( $args['checklist'] ) && is_array( $args['checklist'] ) ? $args['checklist'] : array();
		$can_make  = ! empty( $args['can_make'] );
		$reserved  = ! empty( $args['reserved'] );
		$url       = isset( $args['url'] ) ? (string) $args['url'] : '';

		self::render_notice( isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array() );

		/* translators: %s: the track's name. */
		echo '<h2>' . esc_html( sprintf( __( 'Publishing %s', 'wpcredits-program-manager' ), $label ) ) . '</h2>';

		if ( '' !== $url ) {
			printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Back to the track list', 'wpcredits-program-manager' ) );
		}

		self::render_findings( $flight );
		self::render_columns( $flight, $can_make );
		self::render_adds_status( $flight );

		// Once the site keeps the students' and mentors' record the three Airtable steps are not drawn, and what a new
		// track still needs by hand on the site is said in their place.
		if ( self::site_mode() ) {
			self::render_site_needs( $label, isset( $args['key'] ) ? (string) $args['key'] : '' );
		} else {
			self::render_checklist( $checklist, $track, isset( $flight['choices'] ) && is_array( $flight['choices'] ) ? $flight['choices'] : array() );
		}

		self::render_publish_actions( $flight, $state, $track, $can_make, $reserved, $label );
	}

	/**
	 * The draft's form as a student sees it: empty answers, the controls enabled, nothing to press.
	 *
	 * Drawn through the report form's own renderer, inside the sheet that dresses it on the
	 * student's page, so the preview is faithful to the form's structure rather than to the theme's
	 * pixels (the design's decision 27). The wrapper carries `wpcpm-dashboard` because that is the
	 * element the plugin's stylesheet sets its tokens on; without it the form would draw untokened.
	 *
	 * @param array $args `track`, `label`, `fields`, `state`, `course` and `partners`, as
	 *                    `WPCPM_Track_Builder::preview()` gives them, the screen's `url`, and the
	 *                    `flash` the last press left.
	 */
	public static function render_preview( array $args ) {
		$track  = isset( $args['track'] ) ? (int) $args['track'] : 0;
		$label  = isset( $args['label'] ) ? (string) $args['label'] : '';
		$fields = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array();
		$state  = isset( $args['state'] ) ? (string) $args['state'] : '';
		$url    = isset( $args['url'] ) ? (string) $args['url'] : '';

		self::render_notice( isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array() );

		echo '<h2>';
		printf(
			/* translators: %s: the track's name. */
			esc_html__( 'Previewing %s', 'wpcredits-program-manager' ),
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

		echo '<p class="wpcpm-tracks__preview-note">';
		echo esc_html__( 'The form as a student sees it, with empty answers and no student\'s record. Nothing typed here is kept: there is no Save button and no form behind the controls.', 'wpcredits-program-manager' );
		echo ' ';
		echo esc_html( self::preview_line( $state ) );
		echo '</p>';

		if ( array() === $fields ) {
			echo '<p>' . esc_html__( 'This track has no questions yet, so there is nothing to draw.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		// The course decides where the hours box sits, as it does on the student's page (TRACKS-3),
		// and the partnership line follows them there.
		echo '<div class="wpcpm-dashboard wpcpm-tracks__preview">';
		WPCPM_Student_Report_Form::render_preview(
			$fields,
			isset( $args['course'] ) ? (string) $args['course'] : '',
			isset( $args['partners'] ) ? (string) $args['partners'] : ''
		);
		echo '</div>';
	}

	/**
	 * What the preview is a preview of, against what students have now.
	 *
	 * @param string $state The track's state.
	 * @return string
	 */
	public static function preview_line( $state ) {
		switch ( $state ) {
			case 'published':
				return __( 'The published copy is the same as this draft, so this is the form students on the track have.', 'wpcredits-program-manager' );
			case 'changed':
				return __( 'Students on the track still have the published copy; this draft has changes they do not see yet.', 'wpcredits-program-manager' );
			case 'trash':
				return __( 'This track is in the trash.', 'wpcredits-program-manager' );
		}

		return __( 'Nothing reaches students until the track is published.', 'wpcredits-program-manager' );
	}

	/**
	 * What the preflight refused and what it only warned about.
	 *
	 * @param array $flight The preflight's answer.
	 * @return void
	 */
	private static function render_findings( array $flight ) {
		foreach ( array( 'refusals', 'warnings' ) as $kind ) {
			$findings = isset( $flight[ $kind ] ) ? (array) $flight[ $kind ] : array();

			if ( array() === $findings ) {
				continue;
			}

			$lede = 'refusals' === $kind
				? esc_html__( 'This track cannot be published yet:', 'wpcredits-program-manager' )
				: esc_html__( 'Worth knowing before you publish:', 'wpcredits-program-manager' );

			printf(
				'<div class="notice notice-%1$s inline"><p><strong>%2$s</strong></p><ul class="wpcpm-tracks__findings">',
				'refusals' === $kind ? 'error' : 'warning',
				$lede // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two escaped literals above.
			);

			foreach ( $findings as $finding ) {
				$column = isset( $finding['column'] ) ? (string) $finding['column'] : '';

				echo '<li>';

				if ( '' !== $column ) {
					printf( '<code>%s</code> ', esc_html( $column ) );
				}

				echo esc_html( isset( $finding['message'] ) ? (string) $finding['message'] : '' );
				echo '</li>';
			}

			echo '</ul></div>';
		}
	}

	/**
	 * The columns publishing would create, or the list to make by hand.
	 *
	 * Nothing at all when the preflight stopped before judging a column: no definition, a trashed
	 * track, a base it could not read or a Students Reports table setting the schema does not name.
	 * It then answers `definition` null and no columns, and "Every column this track writes to is
	 * already in the base" would be a verdict nobody reached, drawn under the refusal that says why
	 * (the final fix wave of the deep check of 1.109.1). Asked with `array_key_exists()`, since
	 * `isset()` cannot tell a null from a missing key.
	 *
	 * @param array $flight   The preflight's answer.
	 * @param bool  $can_make Whether a schema token is configured.
	 * @return void
	 */
	private static function render_columns( array $flight, $can_make ) {
		if ( array_key_exists( 'definition', $flight ) && null === $flight['definition'] ) {
			return;
		}

		$create = isset( $flight['columns']['create'] ) ? (array) $flight['columns']['create'] : array();
		$detail = isset( $flight['columns']['detail'] ) ? (array) $flight['columns']['detail'] : array();

		echo '<h3>' . esc_html__( 'Columns', 'wpcredits-program-manager' ) . '</h3>';

		// Once the site keeps the record a track's answers are kept on the enrollment, and the preflight judges no
		// column: nothing is made in Airtable, whatever the base holds.
		if ( self::site_mode() ) {
			echo '<p>' . esc_html__( 'There are no columns to create: a track\'s answers are kept on the site.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		if ( array() === $create ) {
			echo '<p>' . esc_html__( 'Every column this track writes to is already in the base.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		echo '<p>';

		if ( $can_make ) {
			esc_html_e( 'Publishing creates these columns on Students Reports, one at a time:', 'wpcredits-program-manager' );
		} else {
			esc_html_e( 'These columns are missing, and no schema token is configured, so somebody has to create them in Airtable first. Publish again once they are there.', 'wpcredits-program-manager' );
		}

		echo '</p><ul class="wpcpm-tracks__columns">';

		foreach ( $create as $column ) {
			self::render_column(
				(string) $column,
				isset( $detail[ $column ] ) && is_array( $detail[ $column ] ) ? $detail[ $column ] : array()
			);
		}

		echo '</ul>';

		$fields = isset( $flight['fields']['after'] ) ? (int) $flight['fields']['after'] : 0;

		if ( $fields > 0 ) {
			echo '<p class="wpcpm-tracks__count">';
			echo esc_html(
				sprintf(
					/* translators: %d: how many columns the table would hold afterward. */
					__( 'The table would hold %d columns afterward.', 'wpcredits-program-manager' ),
					$fields
				)
			);
			echo '</p>';
		}
	}

	/**
	 * That publishing adds this track's status to the program's settings.
	 *
	 * The preflight says so (decision 13, 7.2 step 2) and nothing showed it: a person publishing a
	 * track had no way to see, before pressing the button, that doing so changes Settings. It says
	 * so of every track, a published track's status being what its
	 * students carry; the line is drawn when the preflight says so.
	 *
	 * @param array $flight The preflight's answer.
	 * @return void
	 */
	private static function render_adds_status( array $flight ) {
		if ( empty( $flight['adds_status'] ) ) {
			return;
		}

		echo '<p class="wpcpm-tracks__count">' . esc_html__( 'Publishing adds this track\'s status to "Currently mentoring" in Settings.', 'wpcredits-program-manager' ) . '</p>';
	}

	/**
	 * One column of the by-hand list: its name, the type Airtable needs, and a select's choices.
	 *
	 * Design spec 7.2 asks for the name, the type and the options, because this list is what
	 * somebody takes to Airtable to create the column: a wrong guess at the type earns
	 * `wpcpm_track_column_conflict` the next time this track is published.
	 *
	 * @param string $column The column name.
	 * @param array  $field  What `WPCPM_Track_Columns::field()` answered for it: `type`, and for
	 *                       a select, `options.choices`.
	 * @return void
	 */
	private static function render_column( $column, array $field ) {
		$type    = isset( $field['type'] ) ? (string) $field['type'] : '';
		$choices = isset( $field['options']['choices'] ) && is_array( $field['options']['choices'] ) ? $field['options']['choices'] : array();

		echo '<li>';
		printf( '<code>%s</code>', esc_html( $column ) );

		if ( '' !== $type ) {
			printf( ' - %s', esc_html( $type ) );
		}

		if ( array() !== $choices ) {
			$names = array();

			foreach ( $choices as $choice ) {
				$names[] = isset( $choice['name'] ) ? (string) $choice['name'] : '';
			}

			echo ' (';
			printf(
				/* translators: %s: a comma-separated list of the choices a select column needs. */
				esc_html__( 'choices: %s', 'wpcredits-program-manager' ),
				esc_html( implode( ', ', $names ) )
			);
			echo ')';
		}

		echo '</li>';
	}

	/**
	 * The three things the site cannot do, each with its tick.
	 *
	 * @param array $checklist What `WPCPM_Track_Publish::checklist()` answered.
	 * @param int   $track     The track.
	 * @param array $choices   The preflight's `choices` (`reports` and `students`, each `ok`,
	 *                         `near` or `missing`), so item 3 shows which table has the choice
	 *                         already and which does not.
	 * @return void
	 */
	private static function render_checklist( array $checklist, $track, array $choices = array() ) {
		if ( array() === $checklist ) {
			return;
		}

		echo '<h3>' . esc_html__( 'What the site cannot do', 'wpcredits-program-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'The site cannot see an Airtable automation either way, so none of these stops a track being published. Each shows here as not done until somebody ticks it.', 'wpcredits-program-manager' ) . '</p>';
		echo '<ul class="wpcpm-tracks__checklist">';

		foreach ( $checklist as $item => $entry ) {
			printf( '<li class="wpcpm-tracks__item%s">', empty( $entry['ticked'] ) ? '' : ' wpcpm-tracks__item--done' );
			printf( '<strong>%s</strong>', esc_html( (string) $entry['label'] ) );
			printf( '<span class="wpcpm-tracks__detail">%s</span>', esc_html( (string) $entry['detail'] ) );

			if ( 'choices' === $item ) {
				self::render_choice_states( $choices );
			}

			if ( ! empty( $entry['ticked'] ) ) {
				// A tick in nobody's name is the site's own: it ticks the four original tracks' items
				// when it publishes them itself, and says so as `when_and_who()` says it of a save.
				$by = (int) $entry['by'];

				if ( $by <= 0 ) {
					$name = __( 'the site itself', 'wpcredits-program-manager' );
				} else {
					$who  = get_userdata( $by );
					$name = $who ? $who->display_name : __( 'somebody', 'wpcredits-program-manager' );
				}

				echo '<span class="wpcpm-tracks__ticked">';
				printf(
					/* translators: 1: who ticked the item, a person's name or "the site itself", 2: a date. */
					esc_html__( 'Ticked by %1$s on %2$s.', 'wpcredits-program-manager' ),
					esc_html( $name ),
					esc_html( wp_date( 'j F Y', (int) $entry['at'] ) )
				);
				echo '</span>';
			}

			self::render_tick(
				empty( $entry['ticked'] ) ? WPCPM_Track_Builder::ACTION_TICK : WPCPM_Track_Builder::ACTION_UNTICK,
				$track,
				(string) $item,
				empty( $entry['ticked'] ) ? __( 'I have done this', 'wpcredits-program-manager' ) : __( 'Undo', 'wpcredits-program-manager' )
			);

			echo '</li>';
		}

		echo '</ul>';
	}

	/**
	 * What a new track still needs by hand once the site keeps the record, in the checklist's list markup and with
	 * no tick: the site cannot tell whether either was done. Both can be met only once the track is live: its welcome
	 * email is listed in Emails from then, under the catalog's label for it, and is sent as shipped until
	 * somebody reads and saves it; a certificate's rule and code are kept by two commands, each taking the track's
	 * key, which refuse a track that is not live.
	 *
	 * @param string $label The track's name.
	 * @param string $key   The track's key.
	 * @return void
	 */
	private static function render_site_needs( $label, $key ) {
		echo '<h3>' . esc_html__( 'What a new track still needs on the site', 'wpcredits-program-manager' ) . '</h3>';
		echo '<ul class="wpcpm-tracks__checklist">';
		echo '<li class="wpcpm-tracks__item">';
		echo esc_html(
			sprintf(
				/* translators: %s: the track's name. */
				__( 'Its welcome email: once the track is live, open Emails on the Administrator Dashboard, read "Track welcome: %s, to the student" and save it.', 'wpcredits-program-manager' ),
				$label
			)
		);
		echo '</li><li class="wpcpm-tracks__item">' . self::certificate_html( $key ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in certificate_html().
	}

	/**
	 * How a track's certificate is set, with the two commands that do it.
	 *
	 * @param string $key The track's key.
	 * @return string Escaped markup.
	 */
	public static function certificate_html( $key ) {
		// Each command in <code>, as the Columns list writes a column's name: the sentence escaped first, then each
		// command escaped inside its own <code>.
		return sprintf(
			/* translators: 1: the command that sets the track's certificate rule, "wp wpcredits track_certificate" and the track's key, 2: the command that keeps its certificate code, "wp wpcredits certificate_code" and the track's key. */
			esc_html__( 'Its certificate, when it gives one: once the track is live, its rule and its code are set from the command line, with %1$s and %2$s. Each command says what it needs.', 'wpcredits-program-manager' ),
			'<code>' . esc_html( 'wp wpcredits track_certificate ' . $key ) . '</code>',
			'<code>' . esc_html( 'wp wpcredits certificate_code ' . $key ) . '</code>'
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record (release 2). False when the reader is not loaded,
	 * for the suites that load this screen without it.
	 *
	 * @return bool
	 */
	public static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The Status choice's state on each table, so checklist item 3 is not the only place a person
	 * can see it: the preflight works this out for both tables (spec 7.1) and only turned a `near`
	 * state into a warning above, leaving `ok` and `missing` unshown.
	 *
	 * @param array $choices `reports` and `students`, each `ok`, `near` or `missing`.
	 * @return void
	 */
	private static function render_choice_states( array $choices ) {
		$tables = array(
			'reports'  => __( 'Students Reports', 'wpcredits-program-manager' ),
			'students' => __( 'Students', 'wpcredits-program-manager' ),
		);

		$lines = array();

		foreach ( $tables as $where => $label ) {
			$lines[] = self::choice_line( $label, isset( $choices[ $where ] ) ? (string) $choices[ $where ] : 'missing' );
		}

		printf( '<span class="wpcpm-tracks__detail">%s</span>', esc_html( implode( ' ', $lines ) ) );
	}

	/**
	 * One table's line for `render_choice_states()`.
	 *
	 * @param string $table_label The table's name, already translated.
	 * @param string $state       `ok`, `near` or `missing`.
	 * @return string
	 */
	private static function choice_line( $table_label, $state ) {
		if ( 'ok' === $state ) {
			/* translators: %s: the table's name. */
			return sprintf( __( '%s already has this choice.', 'wpcredits-program-manager' ), $table_label );
		}

		if ( 'near' === $state ) {
			/* translators: %s: the table's name. */
			return sprintf( __( '%s has a choice close to this one, but not an exact match.', 'wpcredits-program-manager' ), $table_label );
		}

		/* translators: %s: the table's name. */
		return sprintf( __( '%s does not have this choice yet.', 'wpcredits-program-manager' ), $table_label );
	}

	/**
	 * Publish, unpublish and verify, as the track's state allows; one of the four original tracks
	 * is not offered the unpublish, and is told why (the design's decision 38).
	 *
	 * Publish is drawn only when it could actually succeed. With columns pending and no schema
	 * token, `WPCPM_Track_Publish::run()` can only refuse with `wpcpm_track_columns_by_hand` -
	 * design spec 7.2 waits for the preflight to find the columns instead - so that combination
	 * withholds the button rather than handing over one that can only fail.
	 *
	 * A publish that creates columns is drawn with a box for the track's name, which the handler
	 * compares before anything is created (PUBLISH-LEARN-3).
	 *
	 * @param array  $flight   The preflight's answer.
	 * @param string $state    The track's state.
	 * @param int    $track    The track.
	 * @param bool   $can_make Whether a schema token is configured.
	 * @param bool   $reserved Whether the track holds one of the four original tracks' statuses.
	 * @param string $label    The track's name, which a publish that creates columns asks for.
	 * @return void
	 */
	private static function render_publish_actions( array $flight, $state, $track, $can_make, $reserved = false, $label = '' ) {
		echo '<p class="wpcpm-list__actions">';

		$pending     = isset( $flight['columns']['create'] ) ? (array) $flight['columns']['create'] : array();
		$can_publish = ! empty( $flight['ready'] ) && ( array() === $pending || $can_make );

		if ( $can_publish && in_array( $state, array( 'draft', 'changed' ), true ) ) {
			$button = 'changed' === $state
				? __( 'Publish the changes', 'wpcredits-program-manager' )
				: __( 'Publish this track', 'wpcredits-program-manager' );

			if ( array() === $pending ) {
				self::render_button( WPCPM_Track_Builder::ACTION_PUBLISH, $track, $button, __( 'Publishing', 'wpcredits-program-manager' ) );
			} else {
				self::render_publish_confirm( $track, $label, $pending, $button );
			}
		}

		$live = in_array( $state, array( 'published', 'changed' ), true );

		// Not once the site keeps the record, when there is nothing in Airtable to check: a press from a page drawn
		// before the switch is answered by the check's own site-mode sentence.
		if ( $live && ! self::site_mode() ) {
			self::render_button( WPCPM_Track_Builder::ACTION_VERIFY, $track, __( 'Check it against Airtable', 'wpcredits-program-manager' ), __( 'Checking', 'wpcredits-program-manager' ) );
		}

		// Not on one of the four original tracks, which the store never takes off (the design's
		// decision 38): the 150-hour track's form is the one every student on no track reads
		// (decision 34), and the other three are the program's base statuses. The button is not
		// drawn where it could only be refused, and the line under it says why.
		if ( $live && ! $reserved ) {
			self::render_button( WPCPM_Track_Builder::ACTION_UNPUBLISH, $track, __( 'Take it off the live site', 'wpcredits-program-manager' ), __( 'Taking it off', 'wpcredits-program-manager' ) );
		}

		echo '</p>';

		if ( $live && $reserved ) {
			echo '<p class="wpcpm-tracks__count">' . esc_html__( 'The program\'s original tracks always run: edit the track and publish the change instead.', 'wpcredits-program-manager' ) . '</p>';
		}
	}

	/**
	 * Publish behind the track's name, typed: publishing creates columns in Airtable that the site
	 * can never remove, so one press of a link must not make them (the design's section 6; the
	 * product owner, 23 September 2026; PUBLISH-LEARN-3). `handle_publish()` compares the name, and
	 * the columns listed here, which the form carries one hidden field each, with what the
	 * preflight would create at the press (the fix round of PUBLISH-LEARN-3).
	 *
	 * @param int      $track   The track.
	 * @param string   $label   Its name, which is what has to be typed.
	 * @param string[] $pending The columns publishing creates, as the screen lists them.
	 * @param string   $button  What the button says.
	 * @return void
	 */
	private static function render_publish_confirm( $track, $label, array $pending, $button ) {
		$field   = 'wpcpm-confirm-' . (int) $track;
		$columns = count( $pending );

		printf(
			'<form method="post" action="%1$s" class="wpcpm-tracks__confirm" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Publishing', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Track_Builder::ACTION_PUBLISH );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Track_Builder::ACTION_PUBLISH ) . '" />';
		printf( '<input type="hidden" name="track" value="%d" />', (int) $track );

		foreach ( $pending as $column ) {
			printf(
				'<input type="hidden" name="%1$s[]" value="%2$s" />',
				esc_attr( WPCPM_Track_Builder::FIELD_CONFIRM_COLUMNS ),
				esc_attr( (string) $column )
			);
		}

		printf(
			'<label for="%1$s">%2$s</label> ',
			esc_attr( $field ),
			esc_html(
				sprintf(
					/* translators: 1: how many columns publishing creates, 2: the track's name. */
					_n(
						'Publishing creates %1$d column in Airtable, and the site can never remove it. To go ahead, type the name of the track, %2$s:',
						'Publishing creates %1$d columns in Airtable, and the site can never remove them. To go ahead, type the name of the track, %2$s:',
						(int) $columns,
						'wpcredits-program-manager'
					),
					(int) $columns,
					(string) $label
				)
			)
		);
		printf(
			'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" required /> ',
			esc_attr( $field ),
			esc_attr( WPCPM_Track_Builder::FIELD_CONFIRM )
		);
		printf( '<button type="submit" class="button button-primary">%s</button>', esc_html( $button ) );
		echo '</form>';
	}

	/**
	 * One checklist button, which carries the item as well as the track.
	 *
	 * @param string $action The action.
	 * @param int    $track  The track.
	 * @param string $item   The checklist item.
	 * @param string $label  What the button reads.
	 * @return void
	 */
	private static function render_tick( $action, $track, $item, $label ) {
		printf( '<form method="post" action="%s" class="wpcpm-list__form">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( $action );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="track" value="%d" />', (int) $track );
		printf( '<input type="hidden" name="item" value="%s" />', esc_attr( $item ) );
		printf( '<button type="submit" class="button">%s</button>', esc_html( $label ) );
		echo '</form>';
	}

	/**
	 * One track's properties, to read or to edit.
	 *
	 * @param array $args `form` from `WPCPM_Track_Builder::form()`, the screen's `url`, and the
	 *                    `flash` the last press left, whose `values` win over the stored ones so a
	 *                    refusal never makes somebody type their change again. A refused Add or
	 *                    Save of a question flashes `question_values` instead, which belong to the
	 *                    add form below and never to the track's own properties (the whole-branch
	 *                    review).
	 */
	public static function render_form( array $args ) {
		$form            = isset( $args['form'] ) && is_array( $args['form'] ) ? $args['form'] : array();
		$url             = isset( $args['url'] ) ? (string) $args['url'] : '';
		$flash           = isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array();
		$typed           = isset( $flash['values'] ) && is_array( $flash['values'] ) ? $flash['values'] : array();
		$question_values = isset( $flash['question_values'] ) && is_array( $flash['question_values'] ) ? $flash['question_values'] : array();
		$lesson          = isset( $args['lesson'] ) ? (int) $args['lesson'] : 0;

		$problems = self::render_refusal( $flash, array( 'label', 'status', 'key', 'course_url', 'hours_target', 'hue', 'sponsors', 'partners_narrative' ) );

		printf(
			'<p><a href="%1$s">%2$s</a> <a href="%3$s">%4$s</a> <a href="%5$s">%6$s</a></p>',
			esc_url( $url ),
			esc_html__( 'Back to every track', 'wpcredits-program-manager' ),
			esc_url( add_query_arg( 'wpcpm_preview', isset( $form['id'] ) ? (int) $form['id'] : 0, $url ) ),
			esc_html__( 'Preview', 'wpcredits-program-manager' ),
			esc_url( add_query_arg( 'wpcpm_history', isset( $form['id'] ) ? (int) $form['id'] : 0, $url ) ),
			esc_html__( 'History', 'wpcredits-program-manager' )
		);

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( WPCPM_Track_Builder::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Track_Builder::ACTION_SAVE ) . '" />';
		printf( '<input type="hidden" name="track" value="%d" />', (int) $form['id'] );
		printf(
			'<input type="hidden" id="wpcpm-track-revision" name="%1$s" value="%2$s" />',
			esc_attr( WPCPM_Track_Builder::FIELD_REVISION ),
			esc_attr( isset( $form['revision'] ) ? (string) $form['revision'] : '' )
		);

		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( self::track_labels() as $field => $heading ) {
			// The course's ID is not typed since T3c: it is what the link resolves to, shown on the
			// row after the link (decision 31). The partners are ticked, not typed, on the row after
			// the key chip color's, and their narrative is written in a box of many lines under them.
			if ( 'learn_course_id' === $field || 'sponsors' === $field || 'partners_narrative' === $field ) {
				continue;
			}

			$value = array_key_exists( $field, $typed ) ? $typed[ $field ] : ( isset( $form[ $field ] ) ? $form[ $field ] : '' );

			self::render_text_row( $field, $heading, $value, $problems );

			if ( 'course_url' === $field ) {
				self::render_course_row( $form );
			}

			if ( 'hue' === $field ) {
				self::render_partners_row( $form, $typed, $problems );
				self::render_narrative_row( $form, $typed, $problems );
			}
		}

		echo '</tbody></table>';

		printf( '<p class="submit"><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Save the track', 'wpcredits-program-manager' ) );
		echo '</form>';

		self::render_course_press( $form );
		self::render_invite_form( $form );
		self::render_questions( $form, $url, $question_values, $lesson );
	}

	/**
	 * What a press left at the top of a form: the summary of every problem, each linking its box,
	 * or, for a refusal of the whole form and for every other outcome, the notice.
	 *
	 * @param array    $flash  What the last press left.
	 * @param string[] $fields The properties the form draws, in its order.
	 * @return array<string, string> Property => the sentence it was refused with; empty when the
	 *                               press named no box.
	 */
	private static function render_refusal( array $flash, array $fields ) {
		$problems = isset( $flash['problems'] ) && is_array( $flash['problems'] ) ? array_filter( $flash['problems'], 'is_string' ) : array();

		if ( array() === $problems ) {
			self::render_notice( $flash );

			return array();
		}

		$boxes  = array();
		$labels = self::track_labels();

		foreach ( $fields as $field ) {
			$boxes[ $field ] = array(
				// The partners are a group of boxes: the summary links the group, which has an id of its own.
				'id'    => 'sponsors' === $field ? 'wpcpm-sponsors-group' : 'wpcpm_' . $field,
				'label' => $labels[ $field ],
			);
		}

		echo WPCPM_Form_Errors::summary( $problems, $boxes, array( 'class' => WPCPM_Form_Errors::ADMIN_CLASS ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.

		return $problems;
	}

	/**
	 * One property in a text box on its own row, marked when the last press refused it.
	 *
	 * @param string $field    The property.
	 * @param string $heading  What the row is called.
	 * @param mixed  $value    What the box holds.
	 * @param array  $problems Property => the sentence it was refused with.
	 */
	private static function render_text_row( $field, $heading, $value, array $problems ) {
		$id   = 'wpcpm_' . $field;
		$said = isset( $problems[ $field ] ) ? $problems[ $field ] : '';

		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%1$s" value="%3$s"%4$s />%5$s</td></tr>',
			esc_attr( $id ),
			esc_html( $heading ),
			esc_attr( (string) $value ),
			WPCPM_Form_Errors::attrs( $id, $said ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::attrs() escapes what it prints.
			WPCPM_Form_Errors::problem( $id, $said ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::problem() escapes what it prints.
		);
	}

	/**
	 * The course the link resolves to, or why it did not, on the row after the link (decision 31).
	 *
	 * @param array $form The track as `WPCPM_Track_Builder::form()` gives it.
	 */
	private static function render_course_row( array $form ) {
		if ( '' === ( isset( $form['course_url'] ) ? (string) $form['course_url'] : '' ) ) {
			return;
		}

		$text = self::course_sentence( isset( $form['course'] ) && is_array( $form['course'] ) ? $form['course'] : array() );

		printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html__( 'Learn course', 'wpcredits-program-manager' ), esc_html( $text ) );
	}

	/**
	 * The course a track's link resolves to, or why it did not.
	 *
	 * @param array $course `WPCPM_Track_Builder::course_of()`.
	 * @return string
	 */
	public static function course_sentence( array $course ): string {
		$id    = isset( $course['id'] ) ? (int) $course['id'] : 0;
		$title = isset( $course['title'] ) ? (string) $course['title'] : '';
		$error = isset( $course['error'] ) ? (string) $course['error'] : '';

		if ( '' === $error ) {
			return sprintf(
				/* translators: 1: the course's title, 2: its post ID on Learn. */
				__( '%1$s (course %2$d)', 'wpcredits-program-manager' ),
				$title,
				$id
			);
		}

		if ( $id > 0 ) {
			return sprintf(
				/* translators: 1: why the link did not resolve, 2: the course's post ID on Learn. */
				__( '%1$s The link last resolved to course %2$d, which the track keeps.', 'wpcredits-program-manager' ),
				$error,
				$id
			);
		}

		return $error;
	}

	/**
	 * The track's partners, a box each, on the row after the key chip color's.
	 *
	 * The boxes are one group, named for screen readers, as the Sponsors screen's lists are. The
	 * hidden empty value comes first and is posted whatever is ticked, so the handler tells a picker
	 * with nothing ticked from a form that drew none, as those lists do too. Each choice is a sponsor
	 * that may be named today, or one the track names already: one that no longer qualifies, or that
	 * the sponsors store does not know, carries its note and stays ticked until somebody unticks it.
	 *
	 * With nothing to offer and nothing named, the row says so and draws no box and no hidden value,
	 * as the mentor picker's empty row does, so a save leaves the partners as they are.
	 *
	 * @param array $form  The track as `WPCPM_Track_Builder::form()` gives it.
	 * @param array $typed What a refused Save carried back: its `sponsors`, when there, are the
	 *                     boxes ticked in place of the ones the track names.
	 * @param array $problems Field => the sentence a refused Save gave it.
	 */
	private static function render_partners_row( array $form, array $typed, array $problems = array() ) {
		$choices = isset( $form['partner_choices'] ) && is_array( $form['partner_choices'] ) ? $form['partner_choices'] : array();
		$stored  = isset( $form['sponsors'] ) && is_array( $form['sponsors'] ) ? $form['sponsors'] : array();
		$ticked  = array_map( 'strval', array_key_exists( 'sponsors', $typed ) && is_array( $typed['sponsors'] ) ? $typed['sponsors'] : $stored );
		$heading = self::track_labels()['sponsors'];

		if ( array() === $choices ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><p class="description">%2$s</p></td></tr>',
				esc_html( $heading ),
				esc_html__( 'No sponsor is at the Partner tier yet.', 'wpcredits-program-manager' )
			);

			return;
		}

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset id="wpcpm-sponsors-group"%3$s><legend class="screen-reader-text">%1$s</legend><input type="hidden" name="%2$s[]" value="" />',
			esc_html( $heading ),
			esc_attr( WPCPM_Track_Partners::FIELD ),
			isset( $problems['sponsors'] ) ? ' aria-describedby="' . esc_attr( WPCPM_Form_Errors::problem_id( 'wpcpm-sponsors-group' ) ) . '"' : ''
		);

		foreach ( $choices as $record => $choice ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label><br />',
				esc_attr( WPCPM_Track_Partners::FIELD ),
				esc_attr( (string) $record ),
				in_array( (string) $record, $ticked, true ) ? ' checked' : '',
				esc_html( self::partner_name( (array) $choice ) )
			);
		}

		echo '</fieldset>';
		echo isset( $problems['sponsors'] ) ? WPCPM_Form_Errors::problem( 'wpcpm-sponsors-group', $problems['sponsors'] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::problem() escapes what it prints.
		printf(
			'<p class="description">%s</p></td></tr>',
			esc_html__( 'The sponsors that co-brand this track. Only Approved sponsors at the Partner tier are offered; a sponsor whose term ended, or that is paused, stays ticked here until you untick it and stops showing on the site by itself.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The partners' narrative, a box of many lines on the row after the partners'.
	 *
	 * One text for all of the track's partners, which each partner's annual report starts its block
	 * for the track with when the report is drafted, from the track as last published. The site
	 * drafts a partner's report the day after that partner's term ends, so the help says a rewrite is
	 * published before the next partner's term ends. Drawn whatever the partners' row offers, since
	 * the text is the track's and a manager may write it before the first partner's term. The box
	 * stops at the length the save allows, which counts a line break once, as the box does.
	 *
	 * @param array $form  The track as `WPCPM_Track_Builder::form()` gives it.
	 * @param array $typed What a refused Save carried back: its `partners_narrative`, when there, is
	 *                     the text drawn in place of the track's.
	 * @param array $problems Field => the sentence a refused Save gave it.
	 */
	private static function render_narrative_row( array $form, array $typed, array $problems = array() ) {
		$stored = isset( $form['partners_narrative'] ) && is_string( $form['partners_narrative'] ) ? $form['partners_narrative'] : '';
		$text   = array_key_exists( 'partners_narrative', $typed ) && is_scalar( $typed['partners_narrative'] ) ? (string) $typed['partners_narrative'] : $stored;

		$said = isset( $problems['partners_narrative'] ) ? $problems['partners_narrative'] : '';

		printf(
			'<tr><th scope="row"><label for="wpcpm_partners_narrative">%1$s</label></th><td><textarea id="wpcpm_partners_narrative" name="wpcpm_partners_narrative" rows="8" class="large-text" maxlength="%2$d"%5$s>%3$s</textarea>%6$s<p class="description">%4$s</p></td></tr>',
			esc_html( self::track_labels()['partners_narrative'] ),
			(int) WPCPM_Track_Definition::MAX_NARRATIVE,
			esc_textarea( $text ),
			esc_html__( 'One text for all of this track\'s partners; rewrite it each term. When a partner\'s annual report is drafted, which the site does the day after that partner\'s term ends, its block for this track starts with this text as the track was last published: after rewriting it, publish the track before the next partner\'s term ends. Each report keeps its own copy, edited on the report.', 'wpcredits-program-manager' ),
			WPCPM_Form_Errors::attrs( 'wpcpm_partners_narrative', $said ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::attrs() escapes what it prints.
			WPCPM_Form_Errors::problem( 'wpcpm_partners_narrative', $said ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::problem() escapes what it prints.
		);
	}

	/**
	 * "Read the course again", for the day a lesson is added on Learn (decision 31). Its own form,
	 * outside the properties form, since a form cannot sit inside another.
	 *
	 * @param array $form The track as `WPCPM_Track_Builder::form()` gives it.
	 */
	private static function render_course_press( array $form ) {
		if ( '' === ( isset( $form['course_url'] ) ? (string) $form['course_url'] : '' ) ) {
			return;
		}

		// A <div>, not a <p>: `render_button()` draws a <form>, which is flow content and would
		// close a paragraph early (the final review of T3c).
		echo '<div class="wpcpm-tracks__course-press">';
		self::render_button( WPCPM_Track_Builder::ACTION_COURSE, isset( $form['id'] ) ? (int) $form['id'] : 0, __( 'Read the course again', 'wpcredits-program-manager' ) );
		echo '</div>';
	}

	/**
	 * The track's private course invitation link (#298), in a form of its own under the properties:
	 * it is kept apart from the definition (`WPCPM_Track_Invites`), so it never reaches History or
	 * a publish, and Save the track never sends it. Whoever holds the link can join the course, so the box is always
	 * drawn empty, as on the dashboard, and a link is removed by a press of its own.
	 *
	 * @param array $form The track as `WPCPM_Track_Builder::form()` gives it.
	 */
	private static function render_invite_form( array $form ) {
		$track = isset( $form['id'] ) ? (int) $form['id'] : 0;

		if ( $track <= 0 ) {
			return;
		}

		$id   = WPCPM_Track_Invites::FIELD;
		$link = WPCPM_Track_Invites::for_post( $track );

		echo '<h2>' . esc_html__( 'Course invitation link', 'wpcredits-program-manager' ) . '</h2>';

		// An email sent as an Administrator edited it prints the link only where its text holds the placeholder. One
		// that does not is named here, with the way to its text, so the link saved below is not taken for sent.
		$notes = WPCPM_Track_Invites::not_printed_notes( isset( $form['key'] ) ? (string) $form['key'] : '', $link );

		// The welcome is promised only while nothing below says it does not print the link.
		if ( array() === $notes ) {
			echo '<p class="description">' . esc_html__( 'The private join link of this track\'s course group on Learn WordPress. The student welcome prints it under "Join your course on Learn WordPress:" for students on this track, and prints nothing while it is empty. It is kept on this site only, never in the track\'s History.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'The private join link of this track\'s course group on Learn WordPress. It is kept on this site only, never in the track\'s History.', 'wpcredits-program-manager' ) . '</p>';
		}

		if ( array() !== $notes ) {
			$how = sprintf(
				/* translators: %s: a placeholder of an email's text, in braces, as it is typed. */
				__( 'Add %s to the text where the link should stand, or restore the original.', 'wpcredits-program-manager' ),
				WPCPM_Track_Invites::PLACEHOLDER
			);

			foreach ( $notes as $email => $note ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html( $note . ' ' . $how );

				if ( class_exists( 'WPCPM_Emails_View' ) && WPCPM_Emails_View::shown() ) {
					printf( ' <a href="%1$s">%2$s</a>', esc_url( WPCPM_Emails_View::url( '', $email ) ), esc_html__( 'Open the email\'s text', 'wpcredits-program-manager' ) );
				}

				echo '</p></div>';
			}
		}

		if ( '' !== $link ) {
			echo '<p>' . esc_html__( 'There is a link. It is not shown here. Paste a new one to replace it.', 'wpcredits-program-manager' ) . '</p>';
		}

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		self::render_invite_hidden( $track, WPCPM_Track_Invites::FIELD_FRONT );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="url" class="regular-text code" id="%1$s" name="%1$s" value="" placeholder="https://learn.wordpress.org/" autocomplete="off" /></td></tr>',
			esc_attr( $id ),
			esc_html__( 'Invitation link', 'wpcredits-program-manager' )
		);
		echo '</tbody></table>';
		printf( '<p class="submit"><button type="submit" class="button">%s</button></p>', esc_html__( 'Save the invitation link', 'wpcredits-program-manager' ) );
		echo '</form>';

		if ( '' === $link ) {
			return;
		}

		printf(
			'<form method="post" action="%1$s" data-wpcpm-confirm="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( WPCPM_Track_Invites::remove_question() )
		);
		self::render_invite_hidden( $track, WPCPM_Track_Invites::FIELD_REMOVE );
		printf( '<button type="submit" class="button button-link-delete">%s</button>', esc_html__( 'Remove the link', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * What both forms of the course invitation link post beside the box: the nonce, the action, the track and which of the
	 * two it is.
	 *
	 * @param int    $track The track.
	 * @param string $which `WPCPM_Track_Invites::FIELD_FRONT` for the box, `FIELD_REMOVE` for the press that removes.
	 */
	private static function render_invite_hidden( int $track, string $which ): void {
		wp_nonce_field( WPCPM_Track_Builder::ACTION_INVITE );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Track_Builder::ACTION_INVITE ) );
		printf( '<input type="hidden" name="track" value="%d" />', (int) $track );
		printf( '<input type="hidden" name="%s" value="1" />', esc_attr( $which ) );
	}

	/**
	 * The question list under the properties, drawn by the editor's own screen class.
	 *
	 * @param array  $form   The track as `WPCPM_Track_Builder::form()` gives it.
	 * @param string $url    The screen's URL.
	 * @param array  $typed  What a refused Add carried, for the add form to draw again.
	 * @param int    $lesson The lesson "Add a question under this lesson" named, for its group's add form.
	 */
	private static function render_questions( array $form, $url, array $typed = array(), $lesson = 0 ) {
		WPCPM_Track_Editor_Screen::render_questions(
			array(
				'track'     => isset( $form['id'] ) ? (int) $form['id'] : 0,
				'key'       => isset( $form['key'] ) ? (string) $form['key'] : '',
				'questions' => isset( $form['questions'] ) && is_array( $form['questions'] ) ? $form['questions'] : array(),
				'others'    => isset( $form['others'] ) && is_array( $form['others'] ) ? $form['others'] : array(),
				'schema'    => isset( $form['schema'] ) && is_array( $form['schema'] ) ? $form['schema'] : array(),
				'locked'    => isset( $form['locked'] ) && is_array( $form['locked'] ) ? $form['locked'] : array(),
				'lessons'   => isset( $form['lessons'] ) && is_array( $form['lessons'] ) ? $form['lessons'] : array(),
				'learn'     => isset( $form['learn'] ) ? (string) $form['learn'] : '',
				'lesson'    => (int) $lesson,
				'typed'     => $typed,
				'url'       => $url,
			)
		);
	}

	/**
	 * Every track property the form edits, in the words it uses for them.
	 *
	 * One map, read by the track form, by New track for its first four, and by History for a
	 * diff line about the track itself (the design's decision 28).
	 *
	 * @return string[] Property => what its row is called.
	 */
	public static function track_labels() {
		return array(
			'label'              => __( 'Name', 'wpcredits-program-manager' ),
			'status'             => self::status_label(),
			'key'                => __( 'Key', 'wpcredits-program-manager' ),
			'course_url'         => self::site_mode() ? __( 'Course page on Learn WordPress', 'wpcredits-program-manager' ) : __( 'Learn course', 'wpcredits-program-manager' ),
			'learn_course_id'    => __( 'Learn course ID', 'wpcredits-program-manager' ),
			'hours_target'       => __( 'Hours target', 'wpcredits-program-manager' ),
			'hue'                => self::site_mode() ? __( 'Color of its tag', 'wpcredits-program-manager' ) : __( 'Key chip color', 'wpcredits-program-manager' ),
			'sponsors'           => __( 'Partners', 'wpcredits-program-manager' ),
			'partners_narrative' => __( 'Partners\' narrative', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What the status box is called: Airtable's status, or just the status once the site keeps the record.
	 *
	 * @return string
	 */
	private static function status_label() {
		return self::site_mode()
			? __( 'Student status', 'wpcredits-program-manager' )
			: __( 'Airtable status', 'wpcredits-program-manager' );
	}

	/**
	 * A track being started from nothing: its name, its status and its key (the design's 5).
	 *
	 * @param array $args The screen's `url`, and the `flash` the last press left.
	 */
	public static function render_new( array $args ) {
		$url   = isset( $args['url'] ) ? (string) $args['url'] : '';
		$flash = isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array();
		$typed = isset( $flash['values'] ) && is_array( $flash['values'] ) ? $flash['values'] : array();

		$problems = self::render_refusal( $flash, array( 'label', 'status', 'key', 'course_url' ) );

		printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Back to every track', 'wpcredits-program-manager' ) );

		$lede = self::site_mode()
			? __( 'A track from nothing: its name, its status and its key, and the link of the Learn course it follows, when it follows one. With a link, the course\'s lessons are listed beside the questions, and the name is taken from the course when it is left empty. Everything else about the track, and every question, is edited on the page that opens next.', 'wpcredits-program-manager' )
			: __( 'A track from nothing: its name, its Airtable status and its key, and the link of the Learn course it follows, when it follows one. With a link, the course\'s lessons are listed beside the questions, and the name is taken from the course when it is left empty. Everything else about the track, and every question, is edited on the page that opens next.', 'wpcredits-program-manager' );

		echo '<p>' . esc_html( $lede ) . '</p>';

		// Locked at its first press, saying so while the track is made: the handler checks the status
		// and the key, then creates, with no lock between, so two presses that overlap could make two
		// tracks.
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Creating', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Track_Builder::ACTION_NEW );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Track_Builder::ACTION_NEW ) . '" />';

		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( array_intersect_key( self::track_labels(), array_flip( array( 'label', 'status', 'key', 'course_url' ) ) ) as $field => $heading ) {
			self::render_text_row( $field, $heading, array_key_exists( $field, $typed ) ? (string) $typed[ $field ] : '', $problems );
		}

		echo '</tbody></table>';

		printf( '<p class="submit"><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Create the track', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * A copy being started: the three things it cannot share with the track it comes from.
	 *
	 * @param array $args `form` from `WPCPM_Track_Builder::duplicate_form()`, the screen's `url`,
	 *                    and the `flash` the last press left.
	 */
	public static function render_duplicate( array $args ) {
		$form  = isset( $args['form'] ) && is_array( $args['form'] ) ? $args['form'] : array();
		$url   = isset( $args['url'] ) ? (string) $args['url'] : '';
		$flash = isset( $args['flash'] ) && is_array( $args['flash'] ) ? $args['flash'] : array();
		$typed = isset( $flash['values'] ) && is_array( $flash['values'] ) ? $flash['values'] : array();

		$problems = self::render_refusal( $flash, array( 'label', 'status', 'key' ) );

		printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Back to every track', 'wpcredits-program-manager' ) );

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: the name of the track being copied. */
					__( 'Copying %s. Its questions come with the copy. A name, a status and a key of its own are asked for below; the copy starts with no Learn course, no hours target, no partners and no partners\' narrative, which are set on its page.', 'wpcredits-program-manager' ),
					(string) $form['from']
				)
			)
		);

		// Locked at its first press, as New track is, and for the same reason: two presses that
		// overlap could make two copies.
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Copying', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Track_Builder::ACTION_DUPLICATE );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Track_Builder::ACTION_DUPLICATE ) . '" />';
		printf( '<input type="hidden" name="track" value="%d" />', (int) $form['id'] );

		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( array(
			'label'  => __( 'Name', 'wpcredits-program-manager' ),
			'status' => self::status_label(),
			'key'    => __( 'Key', 'wpcredits-program-manager' ),
		) as $field => $heading ) {
			$value = array_key_exists( $field, $typed ) ? $typed[ $field ] : ( isset( $form[ $field ] ) ? $form[ $field ] : '' );

			self::render_text_row( $field, $heading, $value, $problems );
		}

		echo '</tbody></table>';

		printf( '<p class="submit"><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Make the copy', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * One button that posts to `admin-post.php`.
	 *
	 * @param string $action The admin-post action.
	 * @param int    $track  The track it acts on.
	 * @param string $label  What the button says.
	 * @param string $busy   What it says while the press is on its way; the form is posted once
	 *                       (`data-wpcpm-once`) when this is given.
	 */
	private static function render_button( $action, $track, $label, $busy = '' ) {
		printf(
			'<form method="post" action="%1$s"%2$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			'' === $busy ? '' : ' data-wpcpm-once data-wpcpm-busy="' . esc_attr( $busy ) . '"'
		);
		wp_nonce_field( $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		printf( '<input type="hidden" name="track" value="%d" />', (int) $track );
		printf( '<button type="submit" class="button-link">%s</button>', esc_html( $label ) );
		echo '</form>';
	}

	/**
	 * The track's Learn course, when it has one.
	 *
	 * @param array $row One row.
	 */
	private static function render_course( array $row ) {
		$course = isset( $row['course'] ) ? (string) $row['course'] : '';

		if ( '' === $course ) {
			return;
		}

		echo '<br /><a class="wpcpm-tracks__course" href="' . esc_url( $course ) . '">' . esc_html__( 'Learn course', 'wpcredits-program-manager' ) . '</a>';
	}

	/**
	 * The partners the track names, under its name: a lapsed or unknown one with its note, so the
	 * list shows what a save would keep before anybody opens the track.
	 *
	 * @param array $row One row.
	 */
	private static function render_partners( array $row ) {
		$sentence = self::partners_sentence( $row );

		if ( '' !== $sentence ) {
			echo '<br /><span class="wpcpm-tracks__partners">' . esc_html( $sentence ) . '</span>';
		}
	}

	/**
	 * The partners a track names, as the list says them.
	 *
	 * @param array $row One row.
	 * @return string '' for none.
	 */
	public static function partners_sentence( array $row ): string {
		$partners = isset( $row['partners'] ) && is_array( $row['partners'] ) ? $row['partners'] : array();

		if ( array() === $partners ) {
			return '';
		}

		$names = array();

		foreach ( $partners as $partner ) {
			$names[] = self::partner_name( (array) $partner );
		}

		return sprintf(
			/* translators: %s: the sponsors partnering on the track, separated by commas. */
			__( 'Partners: %s', 'wpcredits-program-manager' ),
			implode( ', ', $names )
		);
	}

	/**
	 * A partner's name, with the note a lapsed or unknown one carries: the words the picker and the
	 * list share.
	 *
	 * @param array $choice `label` and `note`, as `WPCPM_Track_Partners::choices()` gives them.
	 * @return string
	 */
	public static function partner_name( array $choice ) {
		$label = isset( $choice['label'] ) ? (string) $choice['label'] : '';
		$note  = isset( $choice['note'] ) ? (string) $choice['note'] : '';

		if ( '' === $note ) {
			return $label;
		}

		return sprintf(
			/* translators: 1: a sponsor's name, 2: a note on it, "no longer a Partner" or "unknown sponsor". */
			__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
			$label,
			$note
		);
	}

	/**
	 * What the last compile left out, and why.
	 *
	 * @param array $skipped The rules it failed.
	 */
	private static function render_skipped( array $skipped ) {
		if ( ! empty( $skipped ) ) {
			echo '<br /><span class="wpcpm-tracks__skipped">' . esc_html( self::skipped_sentence( $skipped ) ) . '</span>';
		}
	}

	/**
	 * The warning about a track the last compile left out.
	 *
	 * @param array $skipped The rules it failed.
	 * @return string
	 */
	public static function skipped_sentence( array $skipped ): string {
		return sprintf(
			/* translators: %s: the rules a track failed, separated by commas. */
			__( 'Left out of the live site by the last compile: %s. Students on it see the 150-hour form until it passes.', 'wpcredits-program-manager' ),
			implode( ', ', array_map( 'strval', $skipped ) )
		);
	}

	/**
	 * A track the site runs from its definition whose status is missing from "Currently
	 * mentoring": the students sync reads only the statuses listed there, and treats every student
	 * it did not read as gone (the deep check of 1.109.1, BUILDER-3).
	 *
	 * @param array $row One row; its `unlisted` is the status the list lacks, or ''.
	 */
	private static function render_unlisted( array $row ) {
		if ( ! empty( $row['unlisted'] ) ) {
			echo '<br /><span class="wpcpm-tracks__unlisted">' . self::unlisted_html( $row ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in unlisted_html().
		}
	}

	/**
	 * The warning about a status missing from "Currently mentoring", with its link to the list.
	 *
	 * @param array $row One row; its `unlisted` is the status the list lacks.
	 * @return string Escaped markup.
	 */
	public static function unlisted_html( array $row ): string {
		// The site's views read the same two lists of statuses, so once the site keeps the record the sentence is about
		// who is current on the site, not about a sync.
		$sentence = self::site_mode()
			? sprintf(
				/* translators: %s: the status the track runs under. */
				__( 'Its status, "%s", is not in "Currently mentoring" in Settings, so the site treats everybody on this track as not current: they are on no mentor\'s list. Add it back there.', 'wpcredits-program-manager' ),
				(string) $row['unlisted']
			)
			: sprintf(
				/* translators: %s: the Airtable status the track runs under. */
				__( 'Its status, "%s", is not in "Currently mentoring" in Settings, so the next students sync treats everybody on this track as having left the program. Add it back there.', 'wpcredits-program-manager' ),
				(string) $row['unlisted']
			);

		return esc_html( $sentence ) . ' ' . WPCPM_Settings_View::link( 'students-on-program', __( 'Open Students on the program', 'wpcredits-program-manager' ) );
	}

	/**
	 * Who published the track last, and when.
	 *
	 * @param array $row One row.
	 * @param bool  $day Whether to say the day alone, as the site writes a date: the Administrator Dashboard does.
	 * @return string
	 */
	public static function published_line( array $row, $day = false ) {
		$at = isset( $row['published_at'] ) ? (int) $row['published_at'] : 0;

		if ( ! $at ) {
			return __( 'Never', 'wpcredits-program-manager' );
		}

		return self::when_and_who( $at, isset( $row['published_by'] ) ? (int) $row['published_by'] : 0, $day ? WPCPM_Dates::day( $at ) : '' );
	}

	/**
	 * A date and time, and who: the words the list, History's saves and the publish log share
	 * (the T3b final review, which found the two screens each keeping a copy).
	 *
	 * A save with nobody signed in, which WP-CLI and the seeding make, is the site's own; an
	 * account since deleted is said to be gone.
	 *
	 * @param int    $at   A Unix timestamp.
	 * @param int    $by   A user ID, or 0 for nobody.
	 * @param string $when The time in words, where the page has its own way to write one.
	 * @return string
	 */
	public static function when_and_who( $at, $by, $when = '' ) {
		$by = (int) $by;

		if ( $by <= 0 ) {
			$who = __( 'the site itself', 'wpcredits-program-manager' );
		} else {
			$user = get_userdata( $by );
			$who  = $user ? $user->display_name : __( 'somebody since removed', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: 1: a date and time, 2: who saved or published the track. */
			__( '%1$s by %2$s', 'wpcredits-program-manager' ),
			'' !== $when ? $when : wp_date( 'Y-m-d H:i', (int) $at ),
			$who
		);
	}

	/**
	 * A state in the words the list uses.
	 *
	 * @param string $state What `WPCPM_Track_Store::state()` answered.
	 * @return string
	 */
	public static function state_label( $state ) {
		$states = array(
			'draft'     => __( 'Draft', 'wpcredits-program-manager' ),
			'published' => __( 'Published', 'wpcredits-program-manager' ),
			'changed'   => __( 'Unpublished changes', 'wpcredits-program-manager' ),
			'trash'     => __( 'In the trash', 'wpcredits-program-manager' ),
		);

		return isset( $states[ $state ] ) ? $states[ $state ] : $state;
	}

	/**
	 * The notice the last press left.
	 *
	 * @param array $flash `status` and `message`.
	 */
	private static function render_notice( array $flash ) {
		if ( empty( $flash['message'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( isset( $flash['status'] ) && in_array( $flash['status'], array( 'error', 'warning' ), true ) ? $flash['status'] : 'success' ),
			esc_html( (string) $flash['message'] )
		);
	}
}
