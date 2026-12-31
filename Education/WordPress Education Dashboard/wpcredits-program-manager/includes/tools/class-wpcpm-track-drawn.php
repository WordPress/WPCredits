<?php
/**
 * Tools - the Track Builder's boxes: what each was drawn with, and what a person changed in it.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The values of a track's details and of one question on their way to a box and back.
 *
 * A form of the Administrator Dashboard carries a mark of every value it was drawn with (`marks()`), so its handler can tell
 * what this person changed (`changed()`) from what somebody else saved meanwhile (`changed_by_both()`), as the settings pages
 * do (`WPCPM_Settings::drawn_fields()`). A form without marks, the old screen's in wp-admin, is read whole.
 *
 * A property's box is named `wpcpm_` and the property, on both screens.
 */
final class WPCPM_Track_Drawn {
	/** The hidden fields with the marks, by property. */
	const FIELD = 'wpcpm_drawn';

	/** The boxes with more than one line. A browser takes the line breaks out of every other. */
	const LINES = array( 'label', 'help', 'note', 'why', 'options', 'partners_narrative' );

	/** The texts a core cleaner reads on the way in, which writes a "<" that opens no tag as an entity (`WPCPM_Typed_Text`). */
	const TEXTS = array( 'label', 'status', 'key', 'help', 'lead', 'subgroup', 'note', 'why', 'partners_narrative' );

	/**
	 * Stored values as their boxes show them: each text as it was typed, and no number for 0 hours.
	 *
	 * @param array $stored Property => value.
	 * @return array The same, not escaped.
	 */
	public static function shown( array $stored ): array {
		foreach ( self::TEXTS as $property ) {
			if ( isset( $stored[ $property ] ) && is_string( $stored[ $property ] ) ) {
				$stored[ $property ] = WPCPM_Typed_Text::typed_text( $stored[ $property ] );
			}
		}

		// 0 hours is no target, and the box of a track with none is empty.
		if ( 0 === ( $stored['hours_target'] ?? null ) ) {
			$stored['hours_target'] = '';
		}

		return $stored;
	}

	/**
	 * The hidden fields a form carries, one for each value that is not empty.
	 *
	 * @param array $stored Property => value, as it is stored; a flag, a number, a text or a list.
	 * @return string Escaped markup.
	 */
	public static function marks( array $stored ): string {
		// A form in which every box was empty is one with marks too.
		$fields = WPCPM_Track_View::hidden( self::FIELD . '[]', '' );

		foreach ( self::shown( $stored ) as $property => $value ) {
			$sent = self::sent( $property, $value );

			if ( '' !== $sent ) {
				$fields .= WPCPM_Track_View::hidden( self::FIELD . '[' . $property . ']', md5( $sent ) );
			}
		}

		return $fields;
	}

	/**
	 * The properties whose box did not come back as it was drawn.
	 *
	 * @param string[] $properties The ones the form has.
	 * @param array    $posted     Property => what was posted, for a box that is not one text.
	 * @return string[]|null Null for a form without marks.
	 */
	public static function changed( array $properties, array $posted = array() ) {
		$marks = self::posted_marks();

		if ( null === $marks ) {
			return null;
		}

		return array_values(
			array_filter(
				$properties,
				static function ( $property ) use ( $marks, $posted ) {
					return self::mark( $property, $posted[ $property ] ?? WPCPM_Request::posted_raw( 'wpcpm_' . $property ) ) !== ( $marks[ $property ] ?? '' );
				}
			)
		);
	}

	/**
	 * Whether a box was drawn with a value, whatever it holds now.
	 *
	 * @param string $property The property.
	 * @param mixed  $value    The value.
	 * @return bool False for a form without marks.
	 */
	public static function drawn_as( string $property, $value ): bool {
		return self::mark( $property, $value ) === ( ( self::posted_marks() ?? array() )[ $property ] ?? null );
	}

	/**
	 * Which of the properties this person changed somebody else changed too, to something else.
	 *
	 * @param string[] $mine   `changed()`.
	 * @param array    $typed  Property => what this person's box holds.
	 * @param array    $stored Property => what is stored now.
	 * @return string[]
	 */
	public static function changed_by_both( array $mine, array $typed, array $stored ): array {
		$marks  = (array) self::posted_marks();
		$stored = self::shown( $stored );

		return array_values(
			array_filter(
				$mine,
				static function ( $property ) use ( $marks, $typed, $stored ) {
					$now = self::mark( $property, $stored[ $property ] ?? '' );

					return ( $marks[ $property ] ?? '' ) !== $now && self::mark( $property, $typed[ $property ] ?? '' ) !== $now;
				}
			)
		);
	}

	/**
	 * What is stored now with this person's changes laid over it, for the boxes of a form that was refused because somebody
	 * else saved meanwhile.
	 *
	 * @param string[] $mine   `changed()`.
	 * @param array    $typed  Property => what this person's box holds.
	 * @param array    $stored Property => what is stored now.
	 * @return array As `shown()` gives it.
	 */
	public static function over( array $mine, array $typed, array $stored ): array {
		return array_intersect_key( $typed, array_flip( $mine ) ) + array_diff_key( self::shown( $stored ), array_flip( $mine ) );
	}

	/**
	 * The texts a form posted, letter for letter, for its boxes to be drawn with again after a refusal.
	 *
	 * @param string[] $properties The ones the form has; any that is no text is passed over.
	 * @return array<string, string> Those that are not empty.
	 */
	public static function typed( array $properties ): array {
		$typed = array();

		foreach ( array_intersect( self::TEXTS, $properties ) as $property ) {
			$text = WPCPM_Request::posted_raw( 'wpcpm_' . $property );

			if ( '' !== (string) $text ) {
				$typed[ $property ] = (string) $text;
			}
		}

		return $typed;
	}

	/**
	 * The texts of which the cleaner would take a part away: something between "<" and ">", or a "%20" in an address.
	 *
	 * @param string[] $properties The ones the form has.
	 * @param string[] $labels     Property => what its box is called.
	 * @return array<string, string> Property => the sentence that refuses it.
	 */
	public static function lost( array $properties, array $labels ): array {
		$lost = array();

		foreach ( self::typed( $properties ) as $property => $text ) {
			if ( WPCPM_Typed_Text::cleaner_loses( $text, 'lines' ) ) {
				$lost[ $property ] = WPCPM_Typed_Text::loss_message( $labels[ $property ] ?? $property );
			}
		}

		return $lost;
	}

	/**
	 * Whether a box came back as it was drawn with this value.
	 *
	 * @param string $property The property, which names the box.
	 * @param mixed  $value    What is stored.
	 * @return bool
	 */
	public static function untouched( string $property, $value ): bool {
		return self::sent( $property, self::shown( array( $property => $value ) )[ $property ] ) === self::sent( $property, WPCPM_Request::posted_raw( 'wpcpm_' . $property ) );
	}

	/**
	 * The marks a form posted, by property; null for a form that has none.
	 *
	 * @return array<string, string>|null
	 */
	private static function posted_marks() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The handler has checked the nonce, and a mark is only ever compared.
		$posted = isset( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : null;

		return is_array( $posted ) ? array_filter( $posted, 'is_string' ) : null;
	}

	/**
	 * A value's mark; '' for an empty box.
	 *
	 * @param string $property The property.
	 * @param mixed  $value    What its box holds or sent.
	 * @return string
	 */
	private static function mark( string $property, $value ): string {
		$sent = self::sent( $property, $value );

		return '' === $sent ? '' : md5( $sent );
	}

	/**
	 * What a browser sends for a box that holds this value, one line ending for all: a flag as 1, a list one a line, and no
	 * line breaks from a box of one line.
	 *
	 * @param string $property The property.
	 * @param mixed  $value    What its box holds or sent.
	 * @return string
	 */
	private static function sent( string $property, $value ): string {
		if ( is_array( $value ) ) {
			$value = array_map( 'strval', $value );

			// The sponsors are ticked in the order of their names, whatever order the track keeps them in.
			if ( 'sponsors' === $property ) {
				sort( $value );
			}

			$value = implode( "\n", $value );
		}

		$value = is_scalar( $value ) ? str_replace( "\r\n", "\n", (string) $value ) : '';

		// No lesson is a choice of its own, with the value 0.
		if ( 'learn_lesson_id' === $property && '0' === $value ) {
			return '';
		}

		return in_array( $property, self::LINES, true ) || 'sponsors' === $property ? $value : str_replace( array( "\r", "\n" ), '', $value );
	}
}
