<?php
/**
 * One track on the Administrator Dashboard's Track Builder: its page, its details, and the two pages that make a track.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The pages Track, Change the details, New track and Duplicate, on the shared parts.
 *
 * It only prints: `WPCPM_Track_Builder` reads the track and its handlers save it, as for the old screen in wp-admin, with
 * the same field names. The details are one form that posts every field, drawn or folded, since the handler reads a field
 * that is not there as emptied (`WPCPM_Track_Builder::posted_definition()`).
 */
final class WPCPM_Track_View {
	/**
	 * The track's page: what it is, its course, and what can be done with it.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left.
	 */
	public static function render( array $frame, int $track, array $flash ): void {
		$form = WPCPM_Track_Builder::form( $track );
		$rows = array_column( WPCPM_Track_Builder::rows(), null, 'id' );
		$row  = $rows[ $track ];
		$box  = isset( $flash['box'] ) ? (string) $flash['box'] : '';

		WPCPM_Tracks_View::render_track_head( $frame, $track, '' );
		WPCPM_Tracks_View::render_message( $flash );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in warnings() and in the parts.
		foreach ( WPCPM_Tracks_View::warnings( $row ) as $warning ) {
			echo WPCPM_UI::intro( '', '', '', $warning, 'wpcpm-tracks-warning' );
		}

		if ( 'changed' === $row['state'] ) {
			$read = sprintf( ' <a href="%1$s">%2$s</a>', esc_url( WPCPM_Tracks_View::page( $track, 'publish' ) ), esc_html__( 'Read what would change', 'wpcredits-program-manager' ) );
			echo WPCPM_UI::intro( '', '', '', esc_html__( 'Your saved changes are not live yet.', 'wpcredits-program-manager' ) . $read );
		}

		echo WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-facts',
				'title' => __( 'Details', 'wpcredits-program-manager' ),
			)
		) . WPCPM_UI::facts( self::facts( $form, $row ) ) . WPCPM_UI::actions(
			array(
				self::link( __( 'Change the details', 'wpcredits-program-manager' ), array( WPCPM_Tracks_View::ARG_PAGE => 'details' ) + self::at( $track ) ),
			)
		) . WPCPM_UI::card_close();
		echo self::course( $form );
		echo self::invite( $form, 'draft' !== $row['state'], WPCPM_Track_Invites::FIELD === $box );
		echo self::choice( $track );
		echo WPCPM_Track_Certificate_View::card( $track, 'draft' !== $row['state'], $flash );
		echo self::copy_or_delete( $row );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * What the track is, in the order of the details page, its narrative last and as wide as the page.
	 *
	 * @param array $form `WPCPM_Track_Builder::form()`.
	 * @param array $row  The track's row of the list.
	 * @return array[] For `WPCPM_UI::facts()`.
	 */
	private static function facts( array $form, array $row ): array {
		$labels   = WPCPM_Track_Builder_Screen::track_labels();
		$none     = __( 'None', 'wpcredits-program-manager' );
		$course   = (string) $form['course_url'];
		$partners = array_map( array( 'WPCPM_Track_Builder_Screen', 'partner_name' ), $row['partners'] );

		return array(
			array(
				'label' => $labels['status'],
				'value' => $form['status'],
			),
			array(
				'label' => $labels['key'],
				'value' => $form['key'],
			),
			array(
				'label' => $labels['course_url'],
				// An address breaks after a slash, where a reader can follow it to the next line.
				'html'  => '' === $course ? '' : sprintf( '<a href="%1$s">%2$s</a>', esc_url( $course ), preg_replace( '#/(?!/|$)#', '/<wbr>', esc_html( $course ) ) ),
				'none'  => $none,
				'long'  => true,
			),
			array(
				'label' => $labels['hours_target'],
				// 0 is no target, as no number is (`WPCPM_Program::has_hours_target()`): the track is not worked to a clock.
				'value' => (int) $form['hours_target'] > 0 ? number_format_i18n( $form['hours_target'] ) : '',
				'none'  => $none,
			),
			array(
				'label' => $labels['sponsors'],
				'value' => implode( ', ', $partners ),
				'none'  => $none,
			),
			array(
				'label' => $labels['hue'],
				'value' => self::hues( $form['hue'] )[ $form['hue'] ],
			),
			array(
				'label' => __( 'Students on it', 'wpcredits-program-manager' ),
				'value' => number_format_i18n( $row['students'] ),
			),
			array(
				'label' => __( 'Last published', 'wpcredits-program-manager' ),
				'value' => WPCPM_Track_Builder_Screen::published_line( $row, true ),
			),
			array(
				'label' => $labels['partners_narrative'],
				'value' => $form['partners_narrative'],
				'none'  => $none,
				'wide'  => true,
			),
		);
	}

	/**
	 * The course on Learn: its title, or why it could not be read, and the press that reads it again.
	 *
	 * @param array $form `WPCPM_Track_Builder::form()`.
	 * @return string Escaped markup; '' for a track with no course.
	 */
	private static function course( array $form ): string {
		if ( '' === $form['course_url'] ) {
			return '';
		}

		$again = self::press(
			WPCPM_Track_Builder::ACTION_COURSE,
			(int) $form['id'],
			array(
				'label' => __( 'Read the course again', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
			)
		);

		return WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-course',
				'title' => WPCPM_Track_Builder_Screen::track_labels()['course_url'],
			)
		) . WPCPM_UI::intro( WPCPM_Track_Builder_Screen::course_sentence( $form['course'] ) )
			. WPCPM_UI::actions( array( $again ), __( 'For the day a lesson is added on Learn WordPress. The site otherwise reads a course once a day.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::card_close();
	}

	/**
	 * The private link a student joins the track's course group with: whether there is one, where it goes, and the forms
	 * that set and remove it.
	 *
	 * Whoever holds the link can join the course, so it is printed nowhere: not in the box, which is always drawn empty, nor
	 * in a message. That is also why Save asks no second question, whose page would repeat what was posted.
	 *
	 * @param array $form `WPCPM_Track_Builder::form()`.
	 * @param bool  $live Whether the track is live.
	 * @param bool  $open Whether the last press refused what was in the box.
	 * @return string Escaped markup.
	 */
	private static function invite( array $form, bool $live, bool $open ): string {
		$track = (int) $form['id'];
		$link  = WPCPM_Track_Invites::for_post( $track );
		$set   = '' !== $link;
		$other = WPCPM_Track_Invites::for_other_course( $track, (array) WPCPM_Track_Store::get( $track ) );
		$tag   = $set ? WPCPM_UI::tag( __( 'Set', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Not set', 'wpcredits-program-manager' ) );
		$out   = WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-invite',
				'title' => __( 'Course invitation link', 'wpcredits-program-manager' ),
				'end'   => $other ? WPCPM_UI::state_tag( 'todo', __( 'To do', 'wpcredits-program-manager' ) ) : $tag,
			)
		);
		$mark  = self::hidden( WPCPM_Track_Invites::FIELD_MARK, WPCPM_Track_Invites::mark( $track, $link ) );
		$notes = WPCPM_Track_Invites::not_printed_notes( (string) $form['key'], $link );

		// The email is promised only while none is named as one that does not print the link.
		if ( array() !== $notes ) {
			$what = __( 'The private link students join this track\'s course group with, on Learn WordPress. It is not shown again after you save it. An email already sent keeps the old link.', 'wpcredits-program-manager' );
		} elseif ( $live ) {
			$what = __( 'New students on this track get it in their welcome email. It is not shown again after you save it. An email already sent keeps the old link.', 'wpcredits-program-manager' );
		} else {
			$what = __( 'New students on this track get it in their welcome email once the track is live. It is not shown again after you save it.', 'wpcredits-program-manager' );
		}

		$out .= WPCPM_UI::intro( '', '', '', trim( esc_html( $what ) . ' ' . WPCPM_Guide_Jobs::link( 'track-invite', __( 'Course invitation link', 'wpcredits-program-manager' ) ) ) );

		if ( $other ) {
			$out .= WPCPM_UI::intro( WPCPM_Track_Invites::other_sentence(), '', '', '', 'wpcpm-tracks-warning' );
		}

		foreach ( $notes as $email => $note ) {
			$out .= WPCPM_UI::intro( '', '', '', self::unprinted( (string) $email, $note ), 'wpcpm-tracks-warning' );
		}

		if ( ! $set ) {
			return $out . self::invite_form( $track, __( 'Save the link', 'wpcredits-program-manager' ), $mark ) . WPCPM_UI::card_close();
		}

		$fold   = array(
			'id'    => 'wpcpm-track-invite-new',
			'title' => __( 'Replace the link', 'wpcredits-program-manager' ),
			'open'  => $open || $other,
		);
		$remove = array(
			'label'   => __( 'Remove the link', 'wpcredits-program-manager' ),
			'kind'    => 'quiet-danger',
			'confirm' => WPCPM_Track_Invites::remove_question(),
			'side'    => 'front',
		);

		return $out . WPCPM_UI::inner_open( $fold ) . self::invite_form( $track, __( 'Save the new link', 'wpcredits-program-manager' ), $mark ) . WPCPM_UI::inner_close()
			. WPCPM_UI::intro( __( 'New students on this track get no join link in their emails. You can paste it again later; the site does not keep a copy.', 'wpcredits-program-manager' ) )
			. self::form( WPCPM_Track_Builder::ACTION_INVITE, $track, self::hidden( WPCPM_Track_Invites::FIELD_REMOVE, '1' ) . $mark . WPCPM_UI::actions( array( WPCPM_UI::button( $remove ) ) ) )
			. WPCPM_UI::card_close();
	}

	/**
	 * The form that saves a course invitation link, its box empty.
	 *
	 * @param int    $track The track.
	 * @param string $label The button's words.
	 * @param string $mark  The field that says which link the page was drawn from.
	 * @return string Escaped markup.
	 */
	private static function invite_form( int $track, string $label, string $mark ): string {
		$box  = array(
			'id'    => WPCPM_Track_Invites::FIELD,
			'name'  => WPCPM_Track_Invites::FIELD,
			'label' => __( 'Invitation link', 'wpcredits-program-manager' ),
			'type'  => 'url',
			'attrs' => array(
				'placeholder'  => 'https://learn.wordpress.org/',
				'autocomplete' => 'off',
			),
		);
		$save = array(
			'label' => $label,
			'kind'  => 'secondary',
			'side'  => 'front',
		);

		return self::form(
			WPCPM_Track_Builder::ACTION_INVITE,
			$track,
			self::hidden( WPCPM_Track_Invites::FIELD_FRONT, '1' ) . $mark . WPCPM_UI::field( $box ) . WPCPM_UI::actions( array( WPCPM_UI::button( $save ) ) )
		);
	}

	/**
	 * Who can choose the track on the registration form (`WPCPM_Track_Choice`), a form of its own: it counts at once, on a
	 * draft too, with nothing to publish.
	 *
	 * @param int $track The track.
	 * @return string Escaped markup.
	 */
	private static function choice( int $track ): string {
		$chosen = WPCPM_Track_Choice::of( $track );
		$group  = array(
			'id'      => 'wpcpm-track-choice-of',
			'legend'  => __( 'Shown to', 'wpcredits-program-manager' ),
			'name'    => WPCPM_Track_Choice::FIELD,
			'type'    => 'radio',
			'options' => WPCPM_Track_Choice::words(),
			'checked' => $chosen,
			'hint'    => __( 'This decides what the registration form shows. A school that has said which tracks it offers shows its students only those. Schools and Administrators can still enroll a student on any track.', 'wpcredits-program-manager' ),
		);
		$save   = array(
			'label' => __( 'Save', 'wpcredits-program-manager' ),
			'kind'  => 'secondary',
			'side'  => 'front',
		);

		return WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-choice',
				'title' => __( 'Who can choose this track', 'wpcredits-program-manager' ),
			)
		) . self::form(
			WPCPM_Track_Builder::ACTION_CHOICE,
			$track,
			self::hidden( WPCPM_Track_Choice::FIELD_DRAWN, $chosen ) . WPCPM_UI::choices( $group ) . ( WPCPM_Track_Choice::TICKED === $chosen ? self::ticked_at( $track ) : '' ) . WPCPM_UI::actions( array( WPCPM_UI::button( $save ) ) )
		) . WPCPM_UI::card_close();
	}

	/**
	 * At how many schools a live track for ticked schools only is ticked: with none, no student sees it on the registration
	 * form, so the line says what to do.
	 *
	 * @param int $track The track.
	 * @return string Escaped markup; empty for a track that is not live, and on a site without the institutions module.
	 */
	private static function ticked_at( int $track ): string {
		$posts  = array_map(
			static function ( $row ) {
				return (int) ( $row['post'] ?? 0 );
			},
			WPCPM_Tracks::live()
		);
		$status = array_search( $track, $posts, true );

		if ( false === $status || ! class_exists( 'WPCPM_Institution_Tracks' ) ) {
			return '';
		}

		$schools = WPCPM_Student_Registration_Form::ticked_at( (string) $status );

		return WPCPM_UI::intro(
			0 === $schools
				? __( 'No school has it ticked, so no student sees it. Tick it under Tracks offered on a school\'s details.', 'wpcredits-program-manager' )
				/* translators: %s: a number of schools. */
				: sprintf( _n( 'Ticked at %s school.', 'Ticked at %s schools.', $schools, 'wpcredits-program-manager' ), number_format_i18n( $schools ) ),
			'muted'
		);
	}

	/**
	 * An email whose text does not print the link, with what to do and the way to its text.
	 *
	 * @param string $email The email's id.
	 * @param string $note  What is wrong with it (`WPCPM_Track_Invites::not_printed_notes()`).
	 * @return string Escaped markup.
	 */
	private static function unprinted( string $email, string $note ): string {
		$how = sprintf(
			/* translators: %s: a placeholder of an email's text, in braces, as it is typed. */
			__( 'Add %s to the text where the link should stand, or restore the original.', 'wpcredits-program-manager' ),
			WPCPM_Track_Invites::PLACEHOLDER
		);

		return esc_html( $note . ' ' . $how ) . self::email_link( $email );
	}

	/**
	 * The way to an email's text, whose address the Emails pages alone write.
	 *
	 * @param string $email The email's id.
	 * @return string Escaped markup, with a space before it; '' when the site has no such tool.
	 */
	public static function email_link( string $email ): string {
		return class_exists( 'WPCPM_Emails_View' ) && WPCPM_Emails_View::shown()
			? sprintf( ' <a href="%1$s">%2$s</a>', esc_url( WPCPM_Emails_View::url( '', $email ) ), esc_html__( 'Open the email\'s text', 'wpcredits-program-manager' ) )
			: '';
	}

	/**
	 * What makes another track of this one, and what deletes one that was never published.
	 *
	 * @param array $row The track's row of the list.
	 * @return string Escaped markup.
	 */
	private static function copy_or_delete( array $row ): string {
		$kept = ! empty( $row['ever_published'] ) || 'published' === $row['state'] || 'changed' === $row['state'];
		$out  = WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-copy',
				'title' => $kept ? __( 'Duplicate', 'wpcredits-program-manager' ) : __( 'Duplicate or delete', 'wpcredits-program-manager' ),
			)
		);
		$out .= WPCPM_UI::intro( __( 'A copy starts as a draft with the same questions and a color of its own. The other details, the course invitation link, who can choose it, the certificate and the students do not come along. This track stays as it is.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::actions( array( self::link( __( 'Duplicate this track', 'wpcredits-program-manager' ), array( WPCPM_Tracks_View::ARG_DUPLICATE => $row['id'] ) ) ) );

		if ( ! $kept ) {
			$out .= WPCPM_UI::intro( __( 'It was never published, so no student is on it. This cannot be undone.', 'wpcredits-program-manager' ) )
				. WPCPM_UI::actions(
					array(
						self::press(
							WPCPM_Track_Editor::ACTION_DELETE,
							(int) $row['id'],
							array(
								'label'   => __( 'Delete this track', 'wpcredits-program-manager' ),
								'kind'    => 'danger',
								'confirm' => WPCPM_Track_Builder_Screen::delete_question( (string) $row['label'] ),
							)
						),
					)
				);
		}

		return $out . WPCPM_UI::card_close();
	}

	/**
	 * The page Change the details: one form and one Save, in four parts.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left; a refused Save's `values` are what its boxes held.
	 */
	public static function render_details( array $frame, int $track, array $flash ): void {
		$form     = WPCPM_Track_Builder::form( $track );
		$marks    = WPCPM_Track_Drawn::marks( array_intersect_key( $form, array_flip( array( 'label', 'course_url', 'hours_target', 'status', 'key', 'sponsors', 'partners_narrative', 'hue' ) ) ) );
		$form     = WPCPM_Track_Drawn::shown( $form );
		$typed    = is_array( $flash['values'] ?? null ) ? $flash['values'] : array();
		$problems = self::problems( $flash );
		$boxes    = self::boxes( array_merge( $form, $typed ), $problems );
		$labels   = WPCPM_Track_Builder_Screen::track_labels();
		$hue      = (string) ( $typed['hue'] ?? $form['hue'] );
		$hues     = self::hues( $hue );

		WPCPM_Tracks_View::render_track_head( $frame, $track, 'details' );
		self::render_refusal( $flash, array( 'label', 'course_url', 'hours_target', 'status', 'key', 'sponsors', 'partners_narrative', 'hue' ) );

		$fold = array(
			'id'     => 'wpcpm-track-color',
			'title'  => $labels['hue'],
			'second' => $hues[ $hue ],
			'open'   => isset( $problems['hue'] ),
		);

		$inner = self::hidden( WPCPM_Track_Builder::FIELD_REVISION, (string) $form['revision'] ) . $marks
			. WPCPM_UI::heading( __( 'Name and course', 'wpcredits-program-manager' ), 'h4' )
			. WPCPM_UI::columns( array( $boxes['label'], $boxes['course_url'], $boxes['hours_target'] ), 3 )
			. WPCPM_UI::heading( __( 'Status and key', 'wpcredits-program-manager' ), 'h4' )
			. ( is_array( WPCPM_Track_Store::published( $track ) ) ? self::fixed( $form ) : WPCPM_UI::columns( array( $boxes['status'], $boxes['key'] ) ) )
			. WPCPM_UI::heading( $labels['sponsors'], 'h4' )
			. self::partners( $form, $typed, $problems )
			. $boxes['partners_narrative']
			. WPCPM_UI::inner_open( $fold ) . $boxes['hue'] . WPCPM_UI::inner_close()
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save the track', 'wpcredits-program-manager' ),
							'side'  => 'front',
						)
					),
				),
				__( 'Nothing reaches students until it is published.', 'wpcredits-program-manager' )
			);

		self::render_card( 'wpcpm-track-details', __( 'Change the details', 'wpcredits-program-manager' ), self::form( WPCPM_Track_Builder::ACTION_SAVE, $track, $inner ) );
	}

	/**
	 * The status and the key of a track that was published: read, and posted as they are, since the store refuses a change
	 * to either.
	 *
	 * @param array $form `WPCPM_Track_Builder::form()`.
	 * @return string Escaped markup.
	 */
	private static function fixed( array $form ): string {
		$labels = WPCPM_Track_Builder_Screen::track_labels();
		$facts  = array();
		$hidden = '';

		foreach ( array( 'status', 'key' ) as $field ) {
			$facts[] = array(
				'label' => $labels[ $field ],
				'value' => $form[ $field ],
			);
			$hidden .= self::hidden( 'wpcpm_' . $field, $form[ $field ] );
		}

		return WPCPM_UI::intro( __( 'A published track keeps both: its students are found by the status, and its emails by the key.', 'wpcredits-program-manager' ), 'muted' )
			. WPCPM_UI::facts( $facts ) . $hidden;
	}

	/**
	 * The sponsors that co-brand the track, a box each: the ones that may be named today, and each one the track names
	 * already, which stays ticked until somebody unticks it.
	 *
	 * The hidden empty value comes first and is posted whatever is ticked, so the handler tells a page with nothing ticked
	 * from one that drew no boxes. With nothing to offer it draws neither, and a Save leaves the partners as they are.
	 *
	 * @param array                 $form     `WPCPM_Track_Builder::form()`.
	 * @param array                 $typed    What a refused Save's boxes held.
	 * @param array<string, string> $problems Property => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function partners( array $form, array $typed, array $problems ): string {
		if ( array() === $form['partner_choices'] ) {
			return WPCPM_UI::intro( __( 'No sponsor is at the Partner tier yet.', 'wpcredits-program-manager' ), 'muted' );
		}

		$choices = array(
			'id'            => 'wpcpm-sponsors-group',
			'legend'        => __( 'Sponsors that co-brand this track', 'wpcredits-program-manager' ),
			'name'          => WPCPM_Track_Partners::FIELD . '[]',
			'options'       => array_map( array( 'WPCPM_Track_Builder_Screen', 'partner_name' ), $form['partner_choices'] ),
			'checked'       => is_array( $typed['sponsors'] ?? null ) ? $typed['sponsors'] : $form['sponsors'],
			'hint'          => __( 'Approved sponsors at the Partner tier. One whose term ended stays ticked until you untick it, and stops showing on the site by itself.', 'wpcredits-program-manager' ),
			'group_problem' => $problems['sponsors'] ?? '',
			'columns'       => true,
		);

		// The summary's link leads to the group, which has no box of its own to lead to.
		return '<div id="wpcpm-sponsors-group" tabindex="-1">' . self::hidden( WPCPM_Track_Partners::FIELD . '[]', '' ) . WPCPM_UI::choices( $choices ) . '</div>';
	}

	/**
	 * The page New track.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param array $flash What the last press left.
	 */
	public static function render_new( array $frame, array $flash ): void {
		$title = __( 'New track', 'wpcredits-program-manager' );
		$name  = array( 'hint' => __( 'Needed unless you give a course page: the track then takes the name of the course.', 'wpcredits-program-manager' ) );
		$boxes = self::boxes( is_array( $flash['values'] ?? null ) ? $flash['values'] : array(), self::problems( $flash ), array( 'label' => $name ) + self::made_boxes() );
		$lede  = __( 'It starts as a draft with no questions. The rest of its details and its questions come next. To start from a track you have, open it and press Duplicate this track.', 'wpcredits-program-manager' );
		$inner = WPCPM_UI::columns( array( $boxes['label'], $boxes['status'], $boxes['key'], $boxes['course_url'] ) )
			. self::submit( __( 'Create the track', 'wpcredits-program-manager' ) );

		WPCPM_Tracks_View::render_head( $frame, $title, $lede, '', WPCPM_Tracks_View::back() );
		self::render_refusal( $flash, array( 'label', 'status', 'key', 'course_url' ) );
		// Sent once: the handler checks the status and the key, then creates, so two presses that overlap could make two.
		self::render_card( 'wpcpm-track-new', __( 'What it is', 'wpcredits-program-manager' ), self::form( WPCPM_Track_Builder::ACTION_NEW, 0, $inner, __( 'Creating', 'wpcredits-program-manager' ) ) );
	}

	/**
	 * The page Duplicate: the three things a copy cannot share with the track it comes from.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track copied.
	 * @param array $flash What the last press left.
	 */
	public static function render_duplicate( array $frame, int $track, array $flash ): void {
		$form  = WPCPM_Track_Builder::duplicate_form( $track );
		$typed = is_array( $flash['values'] ?? null ) ? $flash['values'] : array();
		$boxes = self::boxes( array_merge( $form, $typed ), self::problems( $flash ), self::made_boxes() );
		$inner = WPCPM_UI::columns( array( $boxes['label'], $boxes['status'], $boxes['key'] ), 3 )
			. self::submit( __( 'Make the copy', 'wpcredits-program-manager' ) );
		$lede  = sprintf(
			/* translators: %s: the name of the track being copied. */
			__( 'Copying %s. Its questions come along. The course page, the hours target, the partners and their narrative do not, nor do the course invitation link, who can choose it, the certificate and the students. The copy gets a color of its own. Give it a name of its own.', 'wpcredits-program-manager' ),
			$form['from']
		);

		WPCPM_Tracks_View::render_head( $frame, __( 'Duplicate a track', 'wpcredits-program-manager' ), $lede, '', WPCPM_Tracks_View::back() );
		self::render_refusal( $flash, array( 'label', 'status', 'key' ) );
		// Sent once, as New track is and for the same reason.
		self::render_card( 'wpcpm-track-duplicate', __( 'What is its own', 'wpcredits-program-manager' ), self::form( WPCPM_Track_Builder::ACTION_DUPLICATE, $track, $inner, __( 'Copying', 'wpcredits-program-manager' ) ) );
	}

	/*
	 * The parts of these pages
	 * --------------------------------------------------------------------
	 */

	/**
	 * The boxes of a new track's status and key, which the site fills from the name when they stay empty.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function made_boxes(): array {
		return array(
			'status' => array( 'hint' => __( 'What the record of each student on the track says. Leave it empty to use the name. It is fixed once the track is published.', 'wpcredits-program-manager' ) ),
			'key'    => array( 'hint' => __( 'A short name for the site: 2 to 20 lowercase letters, digits or hyphens. Leave it empty and the site makes it from the name. It is fixed once the track is published.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The boxes of the details, by property, with the ids the old screen gives them.
	 *
	 * @param array                 $values   Property => what the box holds.
	 * @param array<string, string> $problems Property => why it was refused.
	 * @param array                 $own      Property => what this form says of its box, in place of what is said below.
	 * @return array<string, string> Escaped markup.
	 */
	private static function boxes( array $values, array $problems, array $own = array() ): array {
		$labels = WPCPM_Track_Builder_Screen::track_labels();
		$fields = $own + array(
			'label'              => array( 'need' => 'required' ),
			'status'             => array(
				'need' => 'required',
				'hint' => __( 'What the record of each student on the track says. It is fixed once the track is published.', 'wpcredits-program-manager' ),
			),
			'key'                => array(
				'need' => 'required',
				'hint' => __( 'A short name for the site: 2 to 20 lowercase letters, digits or hyphens. It is fixed once the track is published.', 'wpcredits-program-manager' ),
			),
			'course_url'         => array(
				'type' => 'url',
				'hint' => __( 'The address of the course on Learn WordPress. Leave it empty when the track follows none.', 'wpcredits-program-manager' ),
			),
			'hours_target'       => array(
				'type'  => 'number',
				'hint'  => __( 'Leave it empty when the track has none.', 'wpcredits-program-manager' ),
				'attrs' => array( 'min' => 0 ),
			),
			'partners_narrative' => array(
				'type'  => 'textarea',
				'rows'  => 8,
				'hint'  => __( 'One text for all of its partners. A partner\'s annual report starts its block for this track with it, as the track was last published, the day after that partner\'s term ends.', 'wpcredits-program-manager' ),
				'attrs' => array( 'maxlength' => WPCPM_Track_Definition::MAX_NARRATIVE ),
			),
			'hue'                => array(
				'type'    => 'select',
				'options' => self::hues( (string) ( $values['hue'] ?? '' ) ),
			),
		);
		$boxes  = array();

		foreach ( $fields as $field => $about ) {
			$value           = (string) ( $values[ $field ] ?? '' );
			$boxes[ $field ] = WPCPM_UI::field(
				$about + array(
					'id'      => 'wpcpm_' . $field,
					'name'    => 'wpcpm_' . $field,
					'label'   => $labels[ $field ],
					// A text area keeps an entity that was typed by itself.
					'value'   => 'textarea' === ( $about['type'] ?? '' ) ? $value : self::whole( $value ),
					'problem' => $problems[ $field ] ?? '',
				)
			);
		}

		return $boxes;
	}

	/**
	 * The colors of a track's tag by name, with the one a track holds when it is none of them, so that a Save of the page as it was
	 * drawn does not choose another.
	 *
	 * @param string $held The color held.
	 * @return array<string, string>
	 */
	private static function hues( string $held ): array {
		$names = array(
			'blue'   => __( 'Blue', 'wpcredits-program-manager' ),
			'cyan'   => __( 'Cyan', 'wpcredits-program-manager' ),
			'teal'   => __( 'Teal', 'wpcredits-program-manager' ),
			'green'  => __( 'Green', 'wpcredits-program-manager' ),
			'red'    => __( 'Red', 'wpcredits-program-manager' ),
			'pink'   => __( 'Pink', 'wpcredits-program-manager' ),
			'purple' => __( 'Purple', 'wpcredits-program-manager' ),
		);
		$hues  = array();

		foreach ( array_keys( WPCPM_Track_Palette::HUES ) as $hue ) {
			$hues[ $hue ] = $names[ $hue ] ?? $hue;
		}

		return $hues + array( $held => '' === $held ? __( 'None', 'wpcredits-program-manager' ) : $held );
	}

	/**
	 * Why the last Save was refused, by property.
	 *
	 * @param array $flash What the press left.
	 * @return array<string, string>
	 */
	private static function problems( array $flash ): array {
		return isset( $flash['problems'] ) && is_array( $flash['problems'] ) ? array_filter( $flash['problems'], 'is_string' ) : array();
	}

	/**
	 * What the last press said over a form: each problem as a link to its box, or its one sentence.
	 *
	 * @param array    $flash  What the press left.
	 * @param string[] $fields The properties the form draws, in its order.
	 */
	private static function render_refusal( array $flash, array $fields ): void {
		$problems = self::problems( $flash );
		$labels   = WPCPM_Track_Builder_Screen::track_labels();
		$boxes    = array();

		if ( array() === $problems ) {
			WPCPM_Tracks_View::render_message( $flash );

			return;
		}

		foreach ( $fields as $field ) {
			$boxes[ $field ] = array(
				'id'    => 'sponsors' === $field ? 'wpcpm-sponsors-group' : 'wpcpm_' . $field,
				'label' => $labels[ $field ],
			);
		}

		echo WPCPM_Form_Errors::summary( $problems, $boxes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::summary().
	}

	/**
	 * A card with one form in it.
	 *
	 * @param string $id    The card's id.
	 * @param string $title Its title.
	 * @param string $form  Escaped markup.
	 */
	private static function render_card( string $id, string $title, string $form ): void {
		$card = array(
			'id'    => $id,
			'title' => $title,
		);

		echo WPCPM_UI::card_open( $card ) . $form . WPCPM_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and by the caller.
	}

	/**
	 * A form that posts to one of the Track Builder's handlers.
	 *
	 * @param string $action The admin-post action, which is its nonce's too.
	 * @param int    $track  The track it acts on; 0 for none.
	 * @param string $inner  Its fields and its button, escaped markup.
	 * @param string $busy   What the button says while the press is on its way; the form is then sent once.
	 * @param string $attrs  More attributes of the form, escaped, with a space before each.
	 * @return string Escaped markup.
	 */
	public static function form( string $action, int $track, string $inner, string $busy = '', string $attrs = '' ): string {
		return sprintf(
			'<form method="post" action="%1$s"%2$s>%3$s<input type="hidden" name="action" value="%4$s" />%5$s%6$s</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			( '' === $busy ? '' : ' data-wpcpm-once data-wpcpm-busy="' . esc_attr( $busy ) . '"' ) . $attrs,
			WPCPM_UI::nonce( $action ),
			esc_attr( $action ),
			$track > 0 ? self::hidden( 'track', (string) $track ) : '',
			$inner
		);
	}

	/**
	 * A value for an attribute, so that the browser reads it back letter for letter. `esc_attr()` leaves an entity somebody
	 * typed, "&amp;lt;" in a help text, as it is, and the browser would then post the character it stands for.
	 *
	 * @param string $value The value, not escaped; what draws it escapes it.
	 * @return string
	 */
	public static function whole( string $value ): string {
		return str_replace( '&', '&amp;', $value );
	}

	/**
	 * A value a form posts and nobody sees.
	 *
	 * @param string $name  Its name.
	 * @param string $value The value.
	 * @return string Escaped markup.
	 */
	public static function hidden( string $name, string $value ): string {
		return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::whole( $value ) ) . '" />';
	}

	/**
	 * A button that is a form of its own.
	 *
	 * @param string $action The admin-post action.
	 * @param int    $track  The track it acts on.
	 * @param array  $button As `WPCPM_UI::button()` takes it.
	 * @param string $says   Hidden fields beside it, escaped markup: what the press was drawn from.
	 * @return string Escaped markup.
	 */
	public static function press( string $action, int $track, array $button, string $says = '' ): string {
		return self::form( $action, $track, $says . WPCPM_UI::button( $button + array( 'side' => 'front' ) ) );
	}

	/**
	 * The one filled button of a form, under its fields.
	 *
	 * @param string $label Its words.
	 * @return string Escaped markup.
	 */
	private static function submit( string $label ): string {
		$button = array(
			'label' => $label,
			'side'  => 'front',
		);

		return WPCPM_UI::actions( array( WPCPM_UI::button( $button ) ) );
	}

	/**
	 * A plain button that leads to another page of the Track Builder.
	 *
	 * @param string $label Its words.
	 * @param array  $args  The page, as `WPCPM_Tracks_View::url()` takes it.
	 * @return string Escaped markup.
	 */
	private static function link( string $label, array $args ): string {
		return WPCPM_UI::button(
			array(
				'label' => $label,
				'kind'  => 'secondary',
				'href'  => WPCPM_Tracks_View::url( $args ),
				'side'  => 'front',
			)
		);
	}

	/**
	 * A track's own argument.
	 *
	 * @param int $track The track.
	 * @return array<string, int>
	 */
	private static function at( int $track ): array {
		return array( WPCPM_Tracks_View::ARG_TRACK => $track );
	}
}
