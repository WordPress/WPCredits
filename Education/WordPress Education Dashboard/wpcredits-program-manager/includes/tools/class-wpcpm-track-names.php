<?php
/**
 * The names a track's questions are kept under, where the site knows them and nobody has to.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Students' answers are kept under a name each question has. The hours box and the contribution team have one name each,
 * which other parts of the program read, so nobody is asked for it.
 *
 * For the dashboard's Track Builder alone (`WPCPM_Tracks_View::moved()`): the old screen in wp-admin asks for each name.
 */
final class WPCPM_Track_Names {
	/** The field of the button that adds the hours box: nothing is typed for it. */
	const FIELD_HOURS = 'wpcpm_hours_box';

	/** The field that holds the name of which its form has said that other tracks use it: pressed again, it is kept. */
	const FIELD_TOLD = 'wpcpm_name_told';

	/** The hours box as the program's own tracks have it, with the limits that a track of 150 hours needs. */
	const HOURS_BOX = array(
		'type'  => 'number',
		'label' => 'Hours contributed',
		'group' => 'hours',
		'help'  => 'The total you have logged so far.',
		'min'   => 0,
		'max'   => 10000,
		'step'  => 1,
	);

	/** What stands before words that would make a name the program reads as something else (`means_else()`). */
	const NEUTRAL = 'Question: ';

	/**
	 * Why a track cannot ask for the contribution team in one more question.
	 *
	 * @param array  $questions The track's questions, by name.
	 * @param string $mine      The name of the question that is made into one; '' for a new question.
	 * @return string The sentence, not escaped; '' when it can.
	 */
	public static function team_refusal( array $questions, string $mine = '' ): string {
		$held = $questions[ WPCPM_Track_Definition::TEAM_COLUMN ] ?? null;

		if ( null === $held || WPCPM_Track_Definition::TEAM_COLUMN === $mine ) {
			return '';
		}

		$words = WPCPM_Typed_Text::typed_text( (string) ( $held['label'] ?? '' ) );

		if ( 'team' === ( $held['type'] ?? '' ) ) {
			/* translators: %s: the words of the question that asks for the team. */
			return sprintf( __( 'This track asks for the contribution team already, in "%s". A track asks for it once.', 'wpcredits-program-manager' ), $words );
		}

		/* translators: %s: the words of another question. */
		return sprintf( __( 'The contribution team is kept under a name that another question of this track has: "%s". Give that question another name, or remove it.', 'wpcredits-program-manager' ), $words );
	}

	/**
	 * A name for a question nobody gave one: its own words, cut to the length a name may have. Where the name would share its
	 * answers with another question, of this track or of any other, it ends in the track's key, and in a number when that is
	 * taken too.
	 *
	 * @param int    $track      The track.
	 * @param array  $definition Its definition.
	 * @param string $words      The question's words, as they are stored.
	 * @param string $mine       The name of the question itself, which is not another's; '' for a new question.
	 * @return string '' without words.
	 */
	public static function made( int $track, array $definition, string $words, string $mine = '' ): string {
		$words = trim( (string) preg_replace( '/\s+/u', ' ', WPCPM_Request::clean( WPCPM_Typed_Text::typed_text( $words ) ) ) );

		return '' === $words ? '' : self::free( $track, $definition, $words, $mine, false );
	}

	/**
	 * The name of its own that a question takes when it is no longer the one other tracks ask under its name: that name with
	 * the track's key at its end.
	 *
	 * @param int    $track      The track.
	 * @param array  $definition Its definition.
	 * @param string $name       The name it shared.
	 * @return string
	 */
	public static function forked( int $track, array $definition, string $name ): string {
		return self::free( $track, $definition, $name, $name, true );
	}

	/**
	 * A name nobody has, within the length a name may have: some words, with the track's key at their end where they need
	 * one, and a number when that is taken too.
	 *
	 * @param int    $track      The track.
	 * @param array  $definition Its definition.
	 * @param string $words      The words.
	 * @param string $mine       The name of the question itself, which is not another's; '' for a new question.
	 * @param bool   $ends       Whether the key is at the end whatever happens.
	 * @return string
	 */
	private static function free( int $track, array $definition, string $words, string $mine, bool $ends ): string {
		$own   = array_diff( array_map( 'strval', array_keys( (array) ( $definition['questions'] ?? array() ) ) ), array( $mine ) );
		$kept  = array_diff( array_map( 'strval', array_keys( WPCPM_Track_Store::once_published( $track ) ) ), array( $mine ) );
		$known = array( WPCPM_Track_Definition::HOURS_COLUMN, WPCPM_Track_Definition::TEAM_COLUMN );
		$taken = array_fill_keys( array_map( array( self::class, 'folded' ), array_merge( $own, $kept, $known, WPCPM_Tracks::reserved_columns(), ...array_values( self::elsewhere( $track ) ) ) ), true );
		$end   = WPCPM_Track_Questions::fork_name( '', (string) ( $definition['key'] ?? '' ) );
		$name  = self::cut( $words, $ends ? $end : '' );
		$count = $ends ? 2 : 1;

		if ( self::means_else( $name ) ) {
			$words = self::NEUTRAL . $words;
			$name  = self::cut( $words, $ends ? $end : '' );
		}

		while ( isset( $taken[ self::folded( $name ) ] ) || is_int( key( array( $name => true ) ) ) ) {
			$name = self::cut( $words, $end . ( $count > 1 ? ' ' . $count : '' ) );
			++$count;
		}

		return $name;
	}

	/**
	 * Whether the program reads a name as a certificate code's, or keeps its answers for after the program, whichever track
	 * asks it. Somebody can type such a name for a question that is one; the site makes none.
	 *
	 * @param string $name The name.
	 * @return bool
	 */
	private static function means_else( string $name ): bool {
		$name  = self::folded( $name );
		$after = array_intersect_key( WPCPM_People_Fill::COLUMNS['reports'], array_flip( array( 'permanent_email', 'alumni_email', 'alumni_mentoring' ) ) );

		return 0 === strpos( $name, self::folded( WPCPM_People_Fill::CODE_PREFIX ) ) || in_array( $name, array_map( array( self::class, 'folded' ), $after ), true );
	}

	/**
	 * A new track or a copy with what nobody typed: its status is its name, and its key is made from the name, in the letters
	 * a key may have, with a number at its end when it is taken. A name that cannot be a status, as "Paused", or whose first
	 * characters are one already, gets " track" at its end, then a number too: nobody typed it, so nobody can be asked.
	 *
	 * @param array $definition The track, not stored yet.
	 * @return array
	 */
	public static function completed( array $definition ): array {
		$name = trim( (string) $definition['label'] );

		if ( '' === $name ) {
			return $definition;
		}

		if ( '' === trim( (string) $definition['status'] ) ) {
			for ( $count = 0; $count < 1000; $count++ ) {
				$end                  = array( '', ' track' )[ $count ] ?? ' track ' . $count;
				$definition['status'] = self::start( $name, WPCPM_Track_Definition::MAX_STATUS - strlen( $end ) ) . $end;

				if ( ! self::refused( $definition, 'status_' ) ) {
					break;
				}
			}
		}

		if ( '' !== trim( (string) $definition['key'] ) ) {
			return $definition;
		}

		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
		$base = strlen( $base ) < 2 || ctype_digit( $base ) ? rtrim( 'track-' . $base, '-' ) : $base;

		for ( $count = 1; $count < 1000; $count++ ) {
			$end               = $count > 1 ? '-' . $count : '';
			$definition['key'] = rtrim( substr( $base, 0, 20 - strlen( $end ) ), '-' ) . $end;

			if ( ! self::refused( $definition, 'key_' ) ) {
				break;
			}
		}

		return $definition;
	}

	/**
	 * Whether a status or a key cannot be a new track's: another track has it, or the program keeps it for itself.
	 *
	 * @param array  $definition The track, not stored yet.
	 * @param string $about      `status_` or `key_`, which the codes of its problems start with.
	 * @return bool
	 */
	private static function refused( array $definition, string $about ): bool {
		foreach ( array_column( WPCPM_Track_Store::check( 0, $definition ), 'code' ) as $code ) {
			if ( 0 === strpos( (string) $code, $about ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What to say of a name that other tracks use, before it is kept.
	 *
	 * @param int    $track The track.
	 * @param string $name  The name somebody typed.
	 * @return string The sentence, not escaped; '' for a name no other track uses.
	 */
	public static function shared_sentence( int $track, string $name ): string {
		$count = 0;

		foreach ( self::elsewhere( $track ) as $names ) {
			$count += in_array( $name, $names, true ) ? 1 : 0;
		}

		if ( 0 === $count ) {
			return '';
		}

		return sprintf(
			/* translators: %s: a number of tracks. */
			_n( '%s other track keeps answers under this name, so a student who changes tracks keeps the answer.', '%s other tracks keep answers under this name, so a student who changes tracks keeps the answer.', $count, 'wpcredits-program-manager' ),
			number_format_i18n( $count )
		) . ' ' . __( 'To share the name, press the button again. For a name of its own, leave the box empty.', 'wpcredits-program-manager' );
	}

	/**
	 * The names every other track keeps answers under: those of its draft, and those of each copy that was live.
	 *
	 * @param int $track The track left out.
	 * @return array<int, string[]> Track => its names.
	 */
	private static function elsewhere( int $track ): array {
		$names = array();

		foreach ( WPCPM_Track_Store::all_ids() as $id ) {
			$id = (int) $id;

			if ( $id !== $track ) {
				$draft        = WPCPM_Track_Store::get( $id );
				$names[ $id ] = array_map( 'strval', array_keys( (array) ( $draft['questions'] ?? array() ) + WPCPM_Track_Store::once_published( $id ) ) );
			}
		}

		return $names;
	}

	/**
	 * A name in the form two names are compared in, so that no two differ by a capital or a space alone.
	 *
	 * @param string $name The name.
	 * @return string
	 */
	private static function folded( string $name ): string {
		$name = trim( $name );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * Words and an ending, no longer than a name may be. The words give way.
	 *
	 * @param string $words The words.
	 * @param string $end   The ending, or ''.
	 * @return string
	 */
	private static function cut( string $words, string $end ): string {
		return self::start( $words, WPCPM_Track_Definition::MAX_COLUMN - ( function_exists( 'mb_strlen' ) ? mb_strlen( $end, 'UTF-8' ) : strlen( $end ) ) ) . $end;
	}

	/**
	 * As much of some words as there is room for; words that fit stay as they are.
	 *
	 * @param string $words The words.
	 * @param int    $room  How many characters.
	 * @return string
	 */
	private static function start( string $words, int $room ): string {
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $words, 0, $room, 'UTF-8' ) : substr( $words, 0, $room );

		return $cut === $words ? $words : rtrim( $cut );
	}
}
