<?php
/**
 * Administrator Dashboard - the form of one company's record (1.123.143).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form that adds a company and the one that changes its record, on the Administrator Dashboard. What a box holds, what it
 * offers and what a refusal kept come from the class that saves them (`WPCPM_Sponsors`), so this form and the wp-admin one post
 * the same fields; only the drawing is here.
 */
final class WPCPM_Sponsor_Record_Form {

	/** How many characters of the notes a closed line shows. */
	const LINE = 100;

	/**
	 * The record's part of a company's page.
	 *
	 * @param string $key     The company's key.
	 * @param array  $row     Its record.
	 * @param string $message What the last press did, escaped markup, or ''.
	 */
	public static function edit( string $key, array $row, string $message ): void {
		$kept = WPCPM_Flash::kept( WPCPM_Sponsors::typed_form( $key ) );

		$inner = self::summary( 'record', $kept['problems'] )
			. self::fields( 'record', $row, $kept['values'], $kept['problems'], true, '' !== $message )
			. WPCPM_UI::actions(
				array( self::submit( __( 'Save the record', 'wpcredits-program-manager' ) ) ),
				self::before_saving( $key, $row )
			);

		echo WPCPM_Sponsor_Record_View::part_open( 'sponsor-record', __( 'Record', 'wpcredits-program-manager' ), $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in part_open().
		$markup = WPCPM_Sponsor_Record_View::form(
			array(
				'action' => WPCPM_Sponsors::ACTION_EDIT,
				'nonce'  => WPCPM_Sponsors::ACTION_EDIT . '_' . $key,
				'key'    => $key,
				'part'   => 'sponsor-record',
				'busy'   => __( 'Saving', 'wpcredits-program-manager' ),
				'fields' => array(
					'wpcpm_sponsor'               => $key,
					WPCPM_Sponsors::FIELD_VERSION => WPCPM_Sponsors::version( $row ),
				),
			),
			$inner
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		// Its own form, since one cannot stand inside another; the button in the fold The sponsorship posts it.
		WPCPM_Sponsor_Report_Screen::render_not_renewal_form( $key, $row );

		$markup = WPCPM_UI::intro(
			sprintf(
				/* translators: 1: the sponsor's key, 2: its listing handle. */
				__( 'Key: %1$s; listing handle: %2$s', 'wpcredits-program-manager' ),
				$key,
				(string) $row['slug']
			),
			'muted'
		);
		echo $markup . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
	}

	/**
	 * The form that adds a company.
	 *
	 * @param string $message What the last press did, escaped markup, or ''.
	 */
	public static function add( string $message ): void {
		$kept  = WPCPM_Flash::kept( WPCPM_Sponsors::typed_form( '' ) );
		$row   = array_merge( WPCPM_Sponsors_Index::empty_row(), array( 'status' => WPCPM_Sponsors::STATUS_ADDED ) );
		$inner = self::summary( 'add', $kept['problems'] )
			. self::fields( 'add', $row, $kept['values'], $kept['problems'], false )
			. WPCPM_UI::actions(
				array( self::submit( __( 'Add the sponsor', 'wpcredits-program-manager' ) ) ),
				__( 'Its tier, term and mentors are set on its page, once it is added.', 'wpcredits-program-manager' )
			);

		echo WPCPM_Sponsor_Record_View::part_open( 'sponsor-add', __( 'The company', 'wpcredits-program-manager' ), $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in part_open().
		$markup = WPCPM_Sponsor_Record_View::form(
			array(
				'action' => WPCPM_Sponsors::ACTION_ADD,
				'nonce'  => WPCPM_Sponsors::ACTION_ADD,
				'key'    => '',
				'part'   => 'sponsor-add',
				'busy'   => __( 'Adding', 'wpcredits-program-manager' ),
			),
			$inner
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo '</article>';
	}

	/**
	 * The form's one primary button.
	 *
	 * @param string $label Its words.
	 * @return string Escaped markup.
	 */
	private static function submit( string $label ): string {
		return WPCPM_UI::button(
			array(
				'label' => $label,
				'kind'  => 'primary',
				'type'  => 'submit',
				'side'  => 'front',
			)
		);
	}

	/**
	 * What a save does beyond the record, said before the press: nobody is emailed, and a company that stops being Approved
	 * loses its accounts when the setting says so.
	 *
	 * @param string $key The company's key.
	 * @param array  $row Its record.
	 * @return string
	 */
	private static function before_saving( string $key, array $row ): string {
		$detaches = WPCPM_Sponsors_Index::STATUS_APPROVED === $row['status']
			&& 'revoke' === WPCPM_Settings::get_value( 'sponsor_on_inactive', 'keep' )
			&& array() !== WPCPM_Sponsor_Members::members_of( $key );

		return $detaches
			? __( 'Nobody is emailed. Saved with a status other than Approved, its accounts are detached, as the setting says.', 'wpcredits-program-manager' )
			: __( 'Nobody is emailed.', 'wpcredits-program-manager' );
	}

	/**
	 * The list of what a refused save has to have corrected, each a link to its box.
	 *
	 * @param string $form     `record` or `add`.
	 * @param array  $problems Field => sentence.
	 * @return string Escaped markup, or ''.
	 */
	private static function summary( string $form, array $problems ): string {
		return WPCPM_Form_Errors::summary(
			$problems,
			array(
				'name'            => array(
					'id'    => self::id( $form, 'name' ),
					'label' => __( 'Name', 'wpcredits-program-manager' ),
				),
				'website'         => array(
					'id'    => self::id( $form, 'website' ),
					'label' => __( 'Website', 'wpcredits-program-manager' ),
				),
				'contact_email'   => array(
					'id'    => self::id( $form, 'contact_email' ),
					'label' => __( 'Contact email', 'wpcredits-program-manager' ),
				),
				'event_allowance' => array(
					'id'    => self::id( $form, 'event_allowance' ),
					'label' => __( 'Extra events this term', 'wpcredits-program-manager' ),
				),
			),
			array( 'level' => 3 )
		);
	}

	/**
	 * The id of one box.
	 *
	 * @param string $form  `record` or `add`.
	 * @param string $field The field.
	 * @return string
	 */
	private static function id( string $form, string $field ): string {
		return 'wpcpm-' . $form . '-' . str_replace( '_', '-', $field );
	}

	/**
	 * Whether a company's tier has a term, and it is over.
	 *
	 * @param array $row Its record.
	 * @return bool
	 */
	public static function term_over( array $row ): bool {
		return WPCPM_Sponsor_Tiers::is_tier( (string) $row['tier'] ) && WPCPM_Sponsor_Tiers::effective( $row ) !== (string) $row['tier'];
	}

	/**
	 * The names of the mentors a company sponsors, in the order the form lists them. A mentor's status is said only while it is
	 * not Active, since the ones who are need no word.
	 *
	 * @param array $linked The mentors the record links.
	 * @return string[] Not escaped.
	 */
	public static function mentor_names( array $linked ): array {
		$linked = array_map( 'strval', $linked );
		$known  = WPCPM_Mentors_Sync::sponsorship();
		$names  = array();

		foreach ( array_intersect_key( WPCPM_Sponsors::mentor_choices( $linked ), array_flip( $linked ) ) as $id => $named ) {
			$name    = isset( $known[ $id ]['status'], $known[ $id ]['name'] ) && 'Active' === trim( (string) $known[ $id ]['status'] ) ? trim( (string) $known[ $id ]['name'] ) : '';
			$names[] = '' !== $name ? $name : $named;
		}

		return $names;
	}

	/**
	 * A group of the record's fields as a fold: its closed line says what the record holds. It opens by itself when one of its
	 * fields was refused, and when it holds something typed that the refused save did not write.
	 *
	 * @param string $title  The group's name.
	 * @param string $second What the record holds, in words.
	 * @param string $inner  Its fields, escaped markup.
	 * @param bool   $open   Whether it has to be open.
	 * @return string Escaped markup.
	 */
	private static function fold( string $title, string $second, string $inner, bool $open ): string {
		return WPCPM_UI::inner_open(
			array(
				'title'  => $title,
				'second' => $second,
				'open'   => $open,
			)
		) . $inner . WPCPM_UI::inner_close();
	}

	/**
	 * Whether a refused save left one of these fields to correct, or typed and not saved.
	 *
	 * @param string[] $fields   The fields.
	 * @param array    $row      The record.
	 * @param array    $kept     What the refused save kept.
	 * @param array    $problems What it has to have corrected.
	 * @return bool
	 */
	private static function waits( array $fields, array $row, array $kept, array $problems ): bool {
		foreach ( $fields as $field ) {
			if ( isset( $problems[ $field ] ) || ( isset( $kept[ $field ] ) && self::plain( $kept[ $field ] ) !== self::plain( self::drawn( $field, $row ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What the form draws for a field while nothing is kept: what an untouched box posts back.
	 *
	 * @param string $field The field.
	 * @param array  $row   The record.
	 * @return string|string[]
	 */
	private static function drawn( string $field, array $row ) {
		switch ( $field ) {
			case 'support':
			case 'mentors':
				return (array) $row[ $field ];
			case 'event_allowance':
				return (string) WPCPM_Sponsors::granted( $row );
			case 'tier':
				return '' === $row['tier'] ? WPCPM_Sponsor_Tiers::MENTOR : (string) $row['tier'];
			case 'notes':
				return WPCPM_Typed_Text::typed_text( (string) $row['notes'] );
			case 'funded_line':
				return WPCPM_Typed_Text::one_line( WPCPM_Typed_Text::typed_text( (string) $row['funded_line'] ) );
		}

		return (string) $row[ $field ];
	}

	/**
	 * A value with what a browser changes in it taken out, so two that a person sees as the same compare as the same: the kind
	 * of a line's end, the room around a text, the order of a list and its hidden empty value.
	 *
	 * @param mixed $value A text, or a list of them.
	 * @return string|string[]
	 */
	private static function plain( $value ) {
		if ( is_array( $value ) ) {
			$list = array_unique( self::words( $value ) );
			sort( $list );

			return $list;
		}

		return trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
	}

	/**
	 * The entries of a list that hold something.
	 *
	 * @param array $values The list.
	 * @return string[]
	 */
	private static function words( array $values ): array {
		return array_values(
			array_filter(
				array_map( 'strval', $values ),
				static function ( string $word ): bool {
					return '' !== $word;
				}
			)
		);
	}

	/**
	 * What the company offered, in one line: the option it chose, and the first two of what it would like to support.
	 *
	 * @param array $row The record.
	 * @return string
	 */
	private static function offered_line( array $row ): string {
		$said    = self::words( array( $row['option'] ) );
		$support = self::words( (array) $row['support'] );

		if ( array() !== $support ) {
			$some = implode( self::between(), array_slice( $support, 0, 2 ) );
			$left = count( $support ) - 2;

			if ( $left > 0 ) {
				/* translators: 1: the first two of a list, 2: how many more it holds. */
				$some = sprintf( __( '%1$s and %2$s more', 'wpcredits-program-manager' ), $some, number_format_i18n( $left ) );
			}

			/* translators: %s: what a company ticked under Would like to support. */
			$said[] = sprintf( array() === $said ? __( 'Would like to support: %s', 'wpcredits-program-manager' ) : __( 'would like to support: %s', 'wpcredits-program-manager' ), $some );
		}

		return array() === $said ? __( 'Nothing recorded', 'wpcredits-program-manager' ) : implode( self::between(), $said );
	}

	/**
	 * The sponsorship in one line: its tier and term, a report still due, its extra events, and what it funds.
	 *
	 * @param array $row The record.
	 * @return string
	 */
	private static function sponsorship_line( array $row ): string {
		$tier  = WPCPM_Sponsor_Tiers::label( (string) $row['tier'] );
		$until = WPCPM_Dates::day( (string) $row['tier_until'] );
		$extra = WPCPM_Sponsors::granted( $row );
		$funds = self::drawn( 'funded_line', $row );
		$owed  = WPCPM_Sponsor_Report::owed_of( $row );

		if ( '' === $until ) {
			/* translators: %s: a tier's name, such as "Champion". */
			$said = array( sprintf( __( '%s, no term', 'wpcredits-program-manager' ), $tier ) );
		} elseif ( self::term_over( $row ) ) {
			/* translators: 1: a tier's name, 2: the day its term ended. */
			$said = array( sprintf( __( '%1$s, ended on %2$s', 'wpcredits-program-manager' ), $tier, $until ) );
		} else {
			/* translators: 1: a tier's name, 2: the last day of its term. */
			$said = array( sprintf( __( '%1$s until %2$s', 'wpcredits-program-manager' ), $tier, $until ) );
		}

		if ( array() !== $owed ) {
			/* translators: %s: the last day of the term a report is still due for. */
			$said[] = sprintf( __( 'a report is still due for the term to %s', 'wpcredits-program-manager' ), WPCPM_Sponsor_Tiers::format_day( $owed['until'] ) );
		}

		if ( $extra > 0 ) {
			/* translators: %s: a number of events. */
			$said[] = sprintf( __( 'extra events this term: %s', 'wpcredits-program-manager' ), number_format_i18n( $extra ) );
		}

		if ( '' !== $funds ) {
			/* translators: %s: what the sponsorship pays for, as an Administrator wrote it. */
			$said[] = sprintf( __( 'funds: %s', 'wpcredits-program-manager' ), $funds );
		}

		return implode( self::between(), $said );
	}

	/**
	 * The notes in one line, cut where they are long.
	 *
	 * @param array $row The record.
	 * @return string
	 */
	private static function notes_line( array $row ): string {
		$said = trim( (string) preg_replace( '/\s+/u', ' ', self::drawn( 'notes', $row ) ) );

		if ( '' === $said ) {
			return __( 'None', 'wpcredits-program-manager' );
		}

		return mb_strlen( $said, 'UTF-8' ) > self::LINE ? rtrim( mb_substr( $said, 0, self::LINE, 'UTF-8' ) ) . '…' : $said;
	}

	/**
	 * What stands between two values of a closed line, which may hold commas.
	 *
	 * @return string
	 */
	private static function between(): string {
		/* translators: what separates two values in a list of values that may hold commas. */
		return __( '; ', 'wpcredits-program-manager' );
	}

	/**
	 * The form's boxes, the ones that belong together side by side: the company's own in the open, and what it offered, the
	 * sponsorship, its mentors and the notes each in a fold. A company that is being added has nothing to say in a closed line,
	 * so its groups stand open under a heading.
	 *
	 * @param string $form     `record` or `add`.
	 * @param array  $row      The record, or an empty one.
	 * @param array  $kept     What a refused save kept, field => what was posted.
	 * @param array  $problems What it has to have corrected, field => sentence.
	 * @param bool   $edit     Whether the company is on the site already: its sponsorship is set only then.
	 * @param bool   $back     Whether a press has just come back to the form.
	 * @return string Escaped markup.
	 */
	private static function fields( string $form, array $row, array $kept, array $problems, bool $edit, bool $back = false ): string {
		// One line of typing: its value as the store gives it to a box, its limit, its refusal.
		$box = static function ( string $field, string $label, array $more = array() ) use ( $form, $row, $kept, $problems ) {
			if ( isset( WPCPM_Sponsors::TYPED[ $field ] ) ) {
				$more['attrs']['maxlength'] = WPCPM_Typed_Text::drawn_limit( (string) $row[ $field ], WPCPM_Sponsors::MAX_LINE );
			}

			return WPCPM_UI::field(
				$more + array(
					'id'      => self::id( $form, $field ),
					'name'    => 'wpcpm_' . $field,
					'label'   => $label,
					'value'   => WPCPM_Sponsors::box_value( $field, $row, $kept ),
					'problem' => isset( $problems[ $field ] ) ? (string) $problems[ $field ] : '',
				)
			);
		};
		// One choice of a list, with the stored value among them whatever the list holds now.
		$select = static function ( string $field, string $label, array $options, string $stored, array $more = array() ) use ( $form, $kept ) {
			return WPCPM_UI::field(
				$more + array(
					'id'      => self::id( $form, $field ),
					'name'    => 'wpcpm_' . $field,
					'label'   => $label,
					'type'    => 'select',
					'long'    => true,
					'options' => WPCPM_Sponsors::with_stored( $options, $stored ),
					'value'   => isset( $kept[ $field ] ) && is_string( $kept[ $field ] ) ? $kept[ $field ] : $stored,
				)
			);
		};
		$same   = static function ( array $choices ) {
			return array_combine( $choices, $choices );
		};
		$none   = array( '' => __( 'Not chosen', 'wpcredits-program-manager' ) );
		$test   = isset( $kept['test'] ) && is_string( $kept['test'] ) ? '1' === $kept['test'] : ! empty( $row['test'] );

		$out = WPCPM_Sponsor_Record_View::row(
			array(
				$box( 'name', __( 'Name', 'wpcredits-program-manager' ), array( 'need' => 'required' ) ),
				// `inputmode` on a text box: an address box refuses example.com, which is how most people write one.
				$box( 'website', __( 'Website', 'wpcredits-program-manager' ), array( 'attrs' => array( 'inputmode' => 'url' ) ) ),
			),
			'halves'
		);
		$out .= WPCPM_Sponsor_Record_View::row(
			array(
				$select(
					'status',
					__( 'Status', 'wpcredits-program-manager' ),
					$same( WPCPM_Sponsors_Index::STATUSES ),
					(string) $row['status'],
					array(
						'long' => false,
						'hint' => __( 'Only an Approved sponsor can be given an account, and only its offers are shown.', 'wpcredits-program-manager' ),
					)
				),
				$select( 'product_type', __( 'Type of product', 'wpcredits-program-manager' ), $none + $same( WPCPM_Sponsor_Profile::CHOICES['Type of product'] ), (string) $row['product_type'] ),
				$select( 'manager', __( 'Assigned Administrator', 'wpcredits-program-manager' ), WPCPM_Sponsors::manager_choices( $row ), (string) $row['manager'] ),
			)
		);
		$out .= WPCPM_Sponsor_Record_View::row(
			array(
				$box( 'contact_person', __( 'Contact person', 'wpcredits-program-manager' ) ),
				$box(
					'contact_email',
					__( 'Contact email', 'wpcredits-program-manager' ),
					array(
						'type' => 'email',
						'hint' => __( 'Create account makes the account here and sends the invitation.', 'wpcredits-program-manager' ),
					)
				),
			),
			'halves'
		);
		// The hidden 0 before the box, so a form that drew it always says what it holds.
		$out .= '<input type="hidden" name="wpcpm_test" value="0" />' . WPCPM_UI::choices(
			array(
				'id'      => self::id( $form, 'test' ),
				'name'    => 'wpcpm_test',
				'options' => array(
					'1' => array(
						'label' => __( 'Test sponsor: not listed publicly', 'wpcredits-program-manager' ),
						'hint'  => __( 'When ticked, it is on no public list, and students and mentors see no offers, posts or events of it. Its own accounts still see its Sponsor Dashboard.', 'wpcredits-program-manager' ),
					),
				),
				'checked' => $test ? array( '1' ) : array(),
			)
		);

		$offered = WPCPM_Sponsor_Record_View::row( array( $select( 'option', __( 'Sponsorship option', 'wpcredits-program-manager' ), $none + $same( WPCPM_Sponsor_Application::OPTION_CHOICES ), (string) $row['option'] ) ), 'whole' )
			. self::boxes( $form, 'support', __( 'Would like to support', 'wpcredits-program-manager' ), $same( WPCPM_Sponsor_Interests::CHOICES ), (array) $row['support'], $kept );
		$notes   = WPCPM_UI::field(
			array(
				'id'    => self::id( $form, 'notes' ),
				'name'  => 'wpcpm_notes',
				'label' => __( 'Notes', 'wpcredits-program-manager' ),
				'type'  => 'textarea',
				'rows'  => 4,
				'value' => isset( $kept['notes'] ) && is_string( $kept['notes'] ) ? $kept['notes'] : WPCPM_Typed_Text::typed_text( (string) $row['notes'] ),
				'hint'  => __( 'Private. Only Administrators see them; the company never does.', 'wpcredits-program-manager' ),
				'attrs' => array( 'maxlength' => WPCPM_Typed_Text::drawn_limit( (string) $row['notes'], WPCPM_Sponsors::MAX_NOTES ) ),
			)
		);
		$names   = array( __( 'What it offered', 'wpcredits-program-manager' ), __( 'Notes for Administrators', 'wpcredits-program-manager' ) );

		if ( ! $edit ) {
			return $out . WPCPM_UI::heading( $names[0], 'h3' ) . $offered . WPCPM_UI::heading( $names[1], 'h3' ) . $notes;
		}

		// A term that still owes a report has a question in its fold, Not a renewal or none: the closed line says so, and a save
		// comes back to it open.
		$asks  = $back && '' !== WPCPM_Sponsor_Report_Screen::owed_sentence( $row );
		$waits = static function ( array $fields ) use ( $row, $kept, $problems ) {
			return self::waits( $fields, $row, $kept, $problems );
		};

		return $out
			. self::fold( $names[0], self::offered_line( $row ), $offered, $waits( array( 'option', 'support' ) ) )
			. self::fold(
				__( 'The sponsorship', 'wpcredits-program-manager' ),
				self::sponsorship_line( $row ),
				self::sponsorship( $row, $kept, $problems, $box, $select ),
				$asks || $waits( array( 'tier', 'tier_until', 'event_allowance', 'funded_line' ) )
			)
			. self::mentors( $row, $kept, $waits( array( 'mentors' ) ) )
			. self::fold( $names[1], self::notes_line( $row ), $notes, $waits( array( 'notes' ) ) );
	}

	/**
	 * The sponsorship: its tier and term, the report a moved term still owes, its extra events, what it funds and its tracks.
	 *
	 * @param array    $row      The record.
	 * @param array    $kept     What a refused save kept.
	 * @param array    $problems What it has to have corrected.
	 * @param callable $box      One line of typing, from `fields()`.
	 * @param callable $select   One choice of a list, from `fields()`.
	 * @return string Escaped markup.
	 */
	private static function sponsorship( array $row, array $kept, array $problems, callable $box, callable $select ): string {
		$term = array(
			$select(
				'tier',
				__( 'Tier', 'wpcredits-program-manager' ),
				WPCPM_Sponsor_Tiers::labels(),
				'' === $row['tier'] ? WPCPM_Sponsor_Tiers::MENTOR : (string) $row['tier'],
				array(
					'long' => false,
					'hint' => WPCPM_Sponsors::tier_note( $row ),
				)
			),
			$box(
				'tier_until',
				__( 'Term ends', 'wpcredits-program-manager' ),
				array(
					'type' => 'date',
					'hint' => __( 'After this day the sponsor counts as a Friend. Leave it empty for no term; a Friend never has one.', 'wpcredits-program-manager' ),
				)
			),
		);

		// Read on the stored tier, the one the number adds to, so a Champion whose term has ended can be renewed and granted
		// more in one save.
		if ( in_array( WPCPM_Sponsor_Tiers::EVENT_CO_HOSTED, WPCPM_Sponsor_Tiers::events( (string) $row['tier'] ), true ) ) {
			$typed  = isset( $kept['event_allowance'] ) && is_string( $kept['event_allowance'] ) ? WPCPM_Typed_Text::kept_attr( $kept['event_allowance'] ) : (string) WPCPM_Sponsors::granted( $row );
			$other  = WPCPM_Sponsors::other_term( $row );
			$term[] = WPCPM_UI::field(
				array(
					'id'      => self::id( 'record', 'event_allowance' ),
					'name'    => 'wpcpm_event_allowance',
					'label'   => __( 'Extra events this term', 'wpcredits-program-manager' ),
					'type'    => 'number',
					'value'   => $typed,
					'attrs'   => array(
						'min'  => 0,
						'max'  => WPCPM_Sponsors::MAX_EXTRA_EVENTS,
						'step' => 1,
					),
					'problem' => isset( $problems['event_allowance'] ) ? (string) $problems['event_allowance'] : '',
					'hint'    => ( '' !== $other ? $other . ' ' : '' ) . __( 'On top of the one event in its tier. Needs a term. A new Term ends day, saved alone, sets it back to 0.', 'wpcredits-program-manager' ),
				)
			);
		}

		$out = WPCPM_Sponsor_Record_View::row( $term, isset( $term[2] ) ? 'thirds' : 'halves' );

		$due = WPCPM_Sponsor_Report_Screen::owed_sentence( $row );

		if ( '' !== $due ) {
			$out .= '<div class="wpcpm-sponsor-owed">' . WPCPM_UI::intro( $due )
				. WPCPM_UI::actions(
					array(
						WPCPM_UI::button(
							array(
								'label' => __( 'Not a renewal', 'wpcredits-program-manager' ),
								'kind'  => 'secondary',
								'type'  => 'submit',
								'form'  => WPCPM_Sponsor_Report_Screen::NOT_RENEWAL_FORM,
								'side'  => 'front',
							)
						),
					),
					__( 'Moved the day only to correct it? Press Not a renewal, and none is owed. Otherwise the daily run drafts it the day after the old term ends.', 'wpcredits-program-manager' )
				) . '</div>';
		}

		$out .= WPCPM_Sponsor_Record_View::row(
			array(
				$box(
					'funded_line',
					__( 'What the sponsorship funds', 'wpcredits-program-manager' ),
					array( 'hint' => __( 'From Backer up, on the sponsor\'s dashboard and in its report; never on the Partners page. For example: the mentor stipends of the Developer Track.', 'wpcredits-program-manager' ) )
				),
			),
			'whole'
		);

		if ( WPCPM_Sponsor_Tiers::PARTNER === WPCPM_Sponsor_Tiers::effective( $row ) ) {
			$links = WPCPM_Sponsors::track_links( (string) $row['record_id'] );
			$out  .= WPCPM_UI::heading( __( 'Tracks', 'wpcredits-program-manager' ), 'h3' )
				. ( array() === $links
					? WPCPM_UI::intro( __( 'None yet. A track names its partners on the Track Builder; they show here once the track is published.', 'wpcredits-program-manager' ) )
					: WPCPM_UI::intro( '', '', '', implode( ', ', $links ) ) )
				. WPCPM_UI::intro( __( 'Set on each track\'s page on the Track Builder; a partner whose term ends stays named there and stops showing on the site.', 'wpcredits-program-manager' ), 'muted' );
		}

		return $out;
	}

	/**
	 * The mentors the company sponsors: a long list, in a fold of its own whose closed line names the ones chosen.
	 *
	 * @param array $row  The record.
	 * @param array $kept What a refused save kept.
	 * @param bool  $open Whether it has to be open.
	 * @return string Escaped markup.
	 */
	private static function mentors( array $row, array $kept, bool $open ): string {
		$linked  = array_map( 'strval', (array) $row['mentors'] );
		$mentors = WPCPM_Sponsors::mentor_choices( $linked );
		$named   = self::mentor_names( $linked );

		return self::fold(
			__( 'Sponsored mentors', 'wpcredits-program-manager' ),
			array() === $named ? __( 'Nobody chosen', 'wpcredits-program-manager' ) : implode( ', ', $named ),
			array() === $mentors
				? WPCPM_UI::intro( __( 'There is no mentor to choose yet. The mentors of the program are listed here once there is one.', 'wpcredits-program-manager' ), 'muted' )
				: self::boxes( 'record', 'mentors', __( 'Mentors this company sponsors', 'wpcredits-program-manager' ), $mentors, $linked, $kept ),
			$open
		);
	}

	/**
	 * A list of checkboxes in columns, with a hidden empty value first, so a save with none ticked says so.
	 *
	 * @param string $form    `record` or `add`.
	 * @param string $field   The field.
	 * @param string $legend  Its question.
	 * @param array  $choices Value => words.
	 * @param array  $stored  The ones the record holds.
	 * @param array  $kept    What a refused save kept.
	 * @return string Escaped markup.
	 */
	private static function boxes( string $form, string $field, string $legend, array $choices, array $stored, array $kept ): string {
		return sprintf( '<input type="hidden" name="wpcpm_%s[]" value="" />', esc_attr( $field ) ) . WPCPM_UI::choices(
			array(
				'id'      => self::id( $form, $field ),
				'name'    => 'wpcpm_' . $field . '[]',
				'legend'  => $legend,
				'options' => $choices,
				'checked' => isset( $kept[ $field ] ) && is_array( $kept[ $field ] ) ? $kept[ $field ] : $stored,
				'columns' => true,
			)
		);
	}
}
