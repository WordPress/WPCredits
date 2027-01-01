<?php
/**
 * The languages the forms offer a person to tick, and the one a person names beside them.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One list for the mentor application, the institution application, a school's details and a mentor's record: the
 * plugin's own names and the ones an Administrator added from an application.
 *
 * **Another language.** The last box of the list is Another language, with a field to name it. The name is kept in the
 * answer with the ticked ones, last, so it goes wherever the answer goes: onto the application and from there onto the
 * record. Nothing marks it in the answer: a name the list lacks is one somebody typed, or one an older record holds
 * (`unlisted()`), and once an Administrator adds it, it is a name of the list like the others.
 *
 * **On a record** a name that is on the list is spelled as the list has it (`spelled()`): when the record is made from an
 * application, and when its details are saved. Adding a name to the list changes no record.
 *
 * **Two things this list is not.** Students choose from a list of their own (the option `wpcpm_student_languages`), and
 * the language a page is read in is `WPCPM_Language`'s.
 *
 * **Names stay in English and are not translated**: the name is the value, compared and counted as it is written.
 */
final class WPCPM_Spoken_Languages {

	/** The names an Administrator added, a list of strings. */
	const OPTION = 'wpcpm_added_languages';

	/** The longest name taken, in characters. */
	const LONGEST = 40;

	/** The key the box Another language posts under, beside the names ticked. */
	const BOX = 'another';

	/** The key the typed name posts under. */
	const NAME = 'name';

	/** The field a press that adds a name, or takes one off, posts it in. */
	const FIELD = 'wpcpm_language';

	/** What a refused name's redraw holds at the most, in characters: only a hand-made post is longer. */
	private const KEPT = 200;

	/** The names of the plugin's own list, A to Z. */
	private const OWN = array(
		'Bengali',
		'Catalan',
		'Croatian',
		'Czech',
		'Dutch',
		'Egyptian Arabic',
		'English',
		'Finnish',
		'French',
		'German',
		'Greek',
		'Gujarati',
		'Hausa',
		'Hindi',
		'Indonesian',
		'Iranian Persian',
		'Italian',
		'Japanese',
		'Javanese',
		'Korean',
		'Levantine Arabic',
		'Mandarin Chinese',
		'Marathi',
		'Modern Standard Arabic',
		'Nepali',
		'Nigerian Pidgin',
		'Polish',
		'Portuguese',
		'Russian',
		'Spanish',
		'Swahili',
		'Swedish',
		'Tagalog (Filipino)',
		'Tamil',
		'Telugu',
		'Thai',
		'Turkish',
		'Ukrainian',
		'Urdu',
		'Vietnamese',
		'Western Punjabi',
		'Wu Chinese (Shanghainese)',
		'Yue Chinese (Cantonese)',
	);

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every name the forms offer, A to Z.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		$added = self::added();

		return array() === $added ? self::OWN : self::sorted( array_merge( self::OWN, $added ) );
	}

	/**
	 * The names an Administrator added, A to Z. One that has since joined the plugin's own list is not among them.
	 *
	 * @return string[]
	 */
	public static function added(): array {
		$stored = get_option( self::OPTION, array() );
		$seen   = array_fill_keys( array_map( array( __CLASS__, 'fold' ), self::OWN ), true );
		$out    = array();

		foreach ( is_array( $stored ) ? $stored : array() as $name ) {
			$name = is_string( $name ) ? trim( $name ) : '';

			if ( '' !== $name && ! isset( $seen[ self::fold( $name ) ] ) ) {
				$seen[ self::fold( $name ) ] = true;
				$out[]                       = $name;
			}
		}

		return self::sorted( $out );
	}

	/**
	 * Put a name on the list, for every form from now on, written as the list's names are (`written()`). No record changes,
	 * nor what the application holds: names are compared with their case aside, so the one that was typed is listed too.
	 *
	 * @param string $name The name, as an application holds it.
	 * @return string `added`, `listed` when the list has it already, `refused` for what is no name of a language, or
	 *                `failed` when the site did not save it. `said()` has the words of each.
	 */
	public static function add( string $name ): string {
		$clean = self::name_of( $name );

		if ( ! $clean['ok'] ) {
			return 'refused';
		}

		if ( '' !== self::known( $clean['value'] ) ) {
			return 'listed';
		}

		return update_option( self::OPTION, array_merge( self::added(), array( self::written( $clean['value'] ) ) ), false ) ? 'added' : 'failed';
	}

	/**
	 * Take an added name off the list again. No record changes, and the plugin's own names stay.
	 *
	 * @param string $name The name.
	 * @return string `removed`, `unknown` when it is not among the added ones, or `failed` when the site did not save it.
	 */
	public static function remove( string $name ): string {
		$added = self::added();
		$left  = array_values( array_diff( $added, array( $name ) ) );

		if ( $left === $added ) {
			return 'unknown';
		}

		return ( array() === $left ? delete_option( self::OPTION ) : update_option( self::OPTION, $left, false ) ) ? 'removed' : 'failed';
	}

	/**
	 * The name on the list that a name is: itself, itself in another case, or one it is another name of ("Bangla" is
	 * Bengali, `WPCPM_Mentor_Impact::language_aliases()`; "Filipino" is "Tagalog (Filipino)", which gives two). Another
	 * name is read only off the plugin's own names: what an Administrator added in parentheses may be a kind of it.
	 *
	 * @param string $name The name.
	 * @return string '' for one the list lacks.
	 */
	public static function known( string $name ): string {
		$fold  = self::fold( trim( $name ) );
		$names = self::names();
		$every = array_combine( array_map( array( __CLASS__, 'fold' ), $names ), $names );

		if ( isset( $every[ $fold ] ) ) {
			return $every[ $fold ];
		}

		$aliases = class_exists( 'WPCPM_Mentor_Impact' ) ? WPCPM_Mentor_Impact::language_aliases() : array();

		if ( isset( $aliases[ $fold ], $every[ $aliases[ $fold ] ] ) ) {
			return $every[ $aliases[ $fold ] ];
		}

		foreach ( self::OWN as $one ) {
			if ( '' !== $fold && 1 === preg_match( '/\A(.+) \((.+)\)\z/', self::fold( $one ), $half ) && in_array( $fold, array( $half[1], $half[2] ), true ) ) {
				return $one;
			}
		}

		return '';
	}

	/**
	 * The names of an answer that the list lacks, in the answer's order.
	 *
	 * @param array $names The answer.
	 * @return string[]
	 */
	public static function unlisted( array $names ): array {
		return array_values(
			array_filter(
				$names,
				static function ( $name ) {
					return is_string( $name ) && '' !== trim( $name ) && '' === self::known( $name );
				}
			)
		);
	}

	/**
	 * Names as a record holds them: each one that is on the list in any spelling as the list has it, once, and the others
	 * as they are.
	 *
	 * @param string[] $names The names.
	 * @return string[] In the order they were given.
	 */
	public static function spelled( array $names ): array {
		$out = array();

		foreach ( $names as $name ) {
			$known = self::known( (string) $name );
			$out[] = '' !== $known ? $known : (string) $name;
		}

		return array_values( array_unique( $out ) );
	}

	/*
	 * An answer
	 * --------------------------------------------------------------------
	 */

	/**
	 * Clean a typed name, or refuse it with a reason.
	 *
	 * @param mixed    $typed What was typed.
	 * @param string[] $held  Names the record holds that the list lacks: a typed one is not a second of it.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	public static function name_of( $typed, array $held = array() ): array {
		$name = is_scalar( $typed ) ? trim( (string) $typed ) : '';
		// A curly apostrophe and the longer hyphens are what a keyboard puts in by itself.
		$name = (string) preg_replace( array( '/\s+/u', '/[\x{2018}\x{2019}]/u', '/[\x{2010}-\x{2013}]/u' ), array( ' ', "'", '-' ), $name );
		$name = trim( $name );

		if ( '' === $name ) {
			// Bytes that are no text come out empty above.
			return self::refuse( is_scalar( $typed ) && '' !== trim( (string) $typed ) ? 'language_letters' : 'language_missing' );
		}

		if ( 1 !== preg_match( '/\A\(?[\p{L}\p{M}][\p{L}\p{M} \'()-]*\z/u', $name ) ) {
			return self::refuse( 'language_letters' );
		}

		if ( mb_strlen( $name, 'UTF-8' ) > self::LONGEST ) {
			return self::refuse( 'language_long' );
		}

		$known = self::known( $name );

		if ( '' !== $known ) {
			return self::accept( $known );
		}

		foreach ( $held as $one ) {
			if ( self::fold( (string) $one ) === self::fold( $name ) ) {
				return self::accept( (string) $one );
			}
		}

		return self::accept( $name );
	}

	/**
	 * Clean a posted answer: the names ticked, in the list's order, then the ones only the record holds, then the one
	 * that was typed. A name nobody offered is left out, as it always was: only a hand-made request can post one. The box
	 * ticked with no name is refused, and a name with the box not ticked counts.
	 *
	 * @param mixed    $raw  What was posted: a list of names, with `BOX` and `NAME` beside them from a form that asks.
	 * @param string[] $held Names the record holds that the list lacks, each with a box of its own on the record's form.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	public static function clean( $raw, array $held = array() ): array {
		$posted = self::read( $raw );
		$every  = array_merge( self::names(), array_diff( $held, self::names() ) );

		if ( '' !== trim( $posted['typed'] ) || $posted['ticked'] ) {
			$one = self::name_of( $posted['typed'], $held );

			if ( ! $one['ok'] ) {
				return $one;
			}

			$posted['names'][] = $one['value'];
			$every[]           = $one['value'];
		}

		return self::accept( array_values( array_unique( array_intersect( $every, $posted['names'] ) ) ) );
	}

	/**
	 * What of a posted answer a form that comes back holds: the names ticked, the box and what was typed, in the shape a
	 * form posts them in.
	 *
	 * @param mixed    $raw  What was posted.
	 * @param string[] $held As in `clean()`.
	 * @return array
	 */
	public static function kept( $raw, array $held = array() ): array {
		$posted = self::read( $raw );
		$out    = array_values( array_intersect( array_merge( self::names(), $held ), $posted['names'] ) );

		if ( $posted['ticked'] ) {
			$out[ self::BOX ] = '1';
		}

		if ( '' !== $posted['typed'] ) {
			$out[ self::NAME ] = mb_substr( $posted['typed'], 0, self::KEPT, 'UTF-8' );
		}

		return $out;
	}

	/**
	 * An answer as the form draws it, whether it is a cleaned one or what `kept()` handed back.
	 *
	 * @param mixed    $value The answer, or null for none yet.
	 * @param string[] $held  Names the record holds that the list lacks, each with a box of its own on the record's form.
	 * @return array{names:string[],ticked:bool,typed:string} The names ticked that have a box, whether Another language is
	 *                                                        ticked, and what its field holds.
	 */
	public static function drawn( $value, array $held = array() ): array {
		$posted = self::read( $value );
		$names  = array_values( array_intersect( array_merge( self::names(), $held ), $posted['names'] ) );
		$others = array_diff( self::unlisted( $posted['names'] ), $held );
		$typed  = '' !== $posted['typed'] ? $posted['typed'] : (string) end( $others );

		return array(
			'names'  => $names,
			'ticked' => $posted['ticked'] || '' !== $typed,
			'typed'  => $typed,
		);
	}

	/**
	 * What the line of the closed list says is ticked: the names, and the typed one in the place of the box's own words.
	 *
	 * @param array $drawn What `drawn()` answered.
	 * @return string[]
	 */
	public static function words( array $drawn ): array {
		return array_merge( $drawn['names'], $drawn['ticked'] ? array( '' !== trim( $drawn['typed'] ) ? trim( $drawn['typed'] ) : self::label() ) : array() );
	}

	/**
	 * The words of the box.
	 *
	 * @return string
	 */
	public static function label(): string {
		return __( 'Another language', 'wpcredits-program-manager' );
	}

	/**
	 * The words over its field.
	 *
	 * @return string
	 */
	public static function question(): string {
		return __( 'Which language?', 'wpcredits-program-manager' );
	}

	/**
	 * What a refused name is told, at its field.
	 *
	 * @param string $problem A problem `name_of()` gives.
	 * @return string '' for any other.
	 */
	public static function problem_text( string $problem ): string {
		$said = array(
			'language_missing' => __( 'Name the language, or untick Another language.', 'wpcredits-program-manager' ),
			'language_letters' => __( 'Name one language, with letters, spaces, hyphens, apostrophes and parentheses only.', 'wpcredits-program-manager' ),
			'language_long'    => __( 'Use no more than 40 characters.', 'wpcredits-program-manager' ),
		);

		return $said[ $problem ] ?? '';
	}

	/*
	 * On an application
	 * --------------------------------------------------------------------
	 */

	/**
	 * An application's languages as an Administrator reads them: a name the list lacks is marked, and has beside it the
	 * press that puts it on the list. With one such name all stand in one line, the picture the owner approved; with more,
	 * each has a line of its own, so that a mark is never read as another's.
	 *
	 * @param array    $answer The answer.
	 * @param callable $hidden Prints what the press's form sends beside the name: the nonce, the action, the application and
	 *                         the way back.
	 * @return string Escaped markup, '' for no language.
	 */
	public static function marked( array $answer, callable $hidden ): string {
		$answer = array_map( 'strval', array_filter( $answer, 'is_scalar' ) );
		$others = self::unlisted( $answer );
		$listed = implode( ', ', array_diff( $answer, $others ) );

		if ( array() === $others ) {
			return esc_html( $listed );
		}

		if ( 1 === count( $others ) ) {
			return self::marked_line( ( '' !== $listed ? $listed . ', ' : '' ) . $others[0], $others[0], $hidden );
		}

		$out = '' !== $listed ? '<div>' . esc_html( $listed ) . '</div>' : '';

		foreach ( $others as $name ) {
			$out .= self::marked_line( $name, $name, $hidden );
		}

		return $out;
	}

	/**
	 * One line of `marked()`. A name no form would take, which only an older record can hold, has the mark and no press.
	 *
	 * @param string   $words  The line's words.
	 * @param string   $name   The name the list lacks.
	 * @param callable $hidden As in `marked()`.
	 * @return string Escaped markup.
	 */
	private static function marked_line( string $words, string $name, callable $hidden ): string {
		$form = '';

		if ( self::name_of( $name )['ok'] ) {
			ob_start();
			call_user_func( $hidden );
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD ), esc_attr( $name ) );

			$button = WPCPM_UI::button(
				array(
					'kind'    => 'quiet',
					'label'   => __( 'Add to the list', 'wpcredits-program-manager' ),
					'context' => $name,
				)
			);
			$form   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once data-wpcpm-busy="' . esc_attr__( 'Working', 'wpcredits-program-manager' ) . '">' . ob_get_clean() . $button . '</form>';
		}

		return '<div class="wpcpm-ui-unlisted"><span>' . esc_html( $words ) . '</span> ' . WPCPM_UI::tag( __( 'Not on the list', 'wpcredits-program-manager' ), 'amber' ) . ' ' . $form . '</div>';
	}

	/**
	 * Add the name a press on an application posts, if the application holds it.
	 *
	 * @param mixed $answer The application's languages.
	 * @return array{0:string,1:string} What came of it, a key of `said()`, and the name: as the forms have it, once added.
	 */
	public static function add_from( $answer ): array {
		$name    = (string) WPCPM_Request::posted_text( self::FIELD );
		$outcome = '' !== $name && in_array( $name, (array) $answer, true ) ? self::add( $name ) : 'unknown';

		return array( $outcome, 'added' === $outcome ? self::known( $name ) : $name );
	}

	/**
	 * What a press that added a name, or did not, is answered with. The kind of notice stands with the outcome, in the map
	 * of the page it was pressed on.
	 *
	 * @param string $outcome What `add_from()` answered.
	 * @return string The sentence.
	 */
	public static function said( string $outcome ): string {
		$said = array(
			'added'   => __( 'The language is added to the list. The forms for mentors and institutions offer it from now on. To take it off again, open Public forms in Settings.', 'wpcredits-program-manager' ),
			'listed'  => __( 'That language is on the list already, so nothing was changed.', 'wpcredits-program-manager' ),
			'refused' => __( 'That is not the name of one language, so nothing was added.', 'wpcredits-program-manager' ),
			'failed'  => __( 'The site did not save the change, so nothing was added. Press Add to the list again.', 'wpcredits-program-manager' ),
			'unknown' => __( 'That language is not on this application, so nothing was added.', 'wpcredits-program-manager' ),
		);

		return $said[ $outcome ];
	}

	/*
	 * On the two public forms
	 * --------------------------------------------------------------------
	 */

	/**
	 * The box, as the last of a public form's list. A dashboard's is drawn by `WPCPM_UI::choices()`.
	 *
	 * @param string $name  The name the question posts under.
	 * @param array  $drawn What `drawn()` answered.
	 * @return string Escaped markup.
	 */
	public static function box( string $name, array $drawn ): string {
		return sprintf(
			'<label class="wpcpm-field__check"><input type="checkbox" name="%1$s" value="1" data-wpcpm-another%2$s /> <span>%3$s</span></label>',
			esc_attr( $name . '[' . self::BOX . ']' ),
			checked( $drawn['ticked'], true, false ),
			esc_html( self::label() )
		);
	}

	/**
	 * The field that names it, under the boxes and inside their fold. It is in the page whatever a browser runs;
	 * assets/js/forms.js hides it while the box is not ticked.
	 *
	 * @param string $id      The question's id: the field's is `<id>-name`, which a refusal links to.
	 * @param string $name    The name the question posts under.
	 * @param array  $drawn   What `drawn()` answered.
	 * @param string $problem What the last attempt was refused for, or ''.
	 * @return string Escaped markup.
	 */
	public static function field( string $id, string $name, array $drawn, string $problem ): string {
		$said = self::problem_text( $problem );
		$id  .= '-name';

		return sprintf(
			'<p class="wpcpm-field wpcpm-field--another%1$s" data-wpcpm-another-name><label for="%2$s">%3$s</label><input type="text" id="%2$s" name="%4$s" value="%5$s" maxlength="%6$d"%7$s />%8$s</p>',
			'' !== $said ? ' has-problem' : '',
			esc_attr( $id ),
			esc_html( self::question() ),
			esc_attr( $name . '[' . self::NAME . ']' ),
			esc_attr( $drawn['typed'] ),
			self::LONGEST,
			'' !== $said ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-problem' ) . '"' : '',
			'' !== $said ? '<span class="wpcpm-field__problem" id="' . esc_attr( $id . '-problem' ) . '">' . esc_html( $said ) . '</span>' : ''
		);
	}

	/*
	 * Inside
	 * --------------------------------------------------------------------
	 */

	/**
	 * What was posted, apart: the names ticked, whether the box was, and what was typed. Bytes that are no text are no
	 * typing.
	 *
	 * @param mixed $raw The posted value.
	 * @return array{names:string[],ticked:bool,typed:string}
	 */
	private static function read( $raw ): array {
		$raw   = is_array( $raw ) ? $raw : array( $raw );
		$typed = isset( $raw[ self::NAME ] ) && is_scalar( $raw[ self::NAME ] ) ? (string) $raw[ self::NAME ] : '';
		$box   = ! empty( $raw[ self::BOX ] );
		$names = array();

		unset( $raw[ self::BOX ], $raw[ self::NAME ] );

		foreach ( $raw as $name ) {
			if ( is_scalar( $name ) ) {
				$names[] = trim( (string) $name );
			}
		}

		return array(
			'names'  => self::spelled( $names ),
			'ticked' => $box,
			'typed'  => mb_check_encoding( $typed, 'UTF-8' ) ? $typed : '',
		);
	}

	/**
	 * Names A to Z, the case and the accents aside, so Íslenska stands among the I's.
	 *
	 * @param string[] $names The names.
	 * @return string[]
	 */
	private static function sorted( array $names ): array {
		usort(
			$names,
			static function ( $one, $other ) {
				return strcasecmp( remove_accents( $one ), remove_accents( $other ) );
			}
		);

		return $names;
	}

	/**
	 * A name as the forms write it: one typed all in capitals or all in small letters gets a capital first letter in each
	 * word. Any other spelling stays, and so does a name in a script without capitals.
	 *
	 * @param string $name The name.
	 * @return string
	 */
	private static function written( string $name ): string {
		if ( ! in_array( $name, array( mb_strtolower( $name, 'UTF-8' ), mb_strtoupper( $name, 'UTF-8' ) ), true ) ) {
			return $name;
		}

		// An apostrophe stands inside a word: K'iche'.
		return (string) preg_replace_callback(
			'/(\p{L})([\p{L}\p{M}\']*)/u',
			static function ( $word ) {
				return mb_convert_case( $word[1], MB_CASE_TITLE, 'UTF-8' ) . mb_strtolower( $word[2], 'UTF-8' );
			},
			$name
		);
	}

	/**
	 * A name as it is compared: its case aside.
	 *
	 * @param string $name The name.
	 * @return string
	 */
	private static function fold( string $name ): string {
		return mb_strtolower( $name, 'UTF-8' );
	}

	/**
	 * A cleaned value, in the shape of `WPCPM_Field_Value::clean()`.
	 *
	 * @param mixed $value The value.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function accept( $value ): array {
		return array(
			'ok'      => true,
			'value'   => $value,
			'problem' => '',
		);
	}

	/**
	 * A refused value, and why.
	 *
	 * @param string $problem A key of `problem_text()`.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function refuse( string $problem ): array {
		return array(
			'ok'      => false,
			'value'   => null,
			'problem' => $problem,
		);
	}
}
