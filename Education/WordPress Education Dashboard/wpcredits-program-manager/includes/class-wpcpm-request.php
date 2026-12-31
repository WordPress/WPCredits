<?php
/**
 * Reading view state out of the current request.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitized reads of the arguments that describe *which page* this is.
 *
 * Which mentor a manager is inspecting, which month a calendar is showing, which student
 * card is open: all of it read-only, all of it safe to take from the query string, and all
 * of it previously written out longhand at eleven separate sites in three slightly
 * different shapes.
 *
 * Collecting it here buys two things. The `unslash → sanitize → default` sequence is
 * written once instead of eleven times, so it cannot be got subtly wrong in the twelfth
 * place; and the `phpcs:ignore` that says "this is view state, not form data" lives beside
 * the three reads it describes rather than being copied next to every caller - where, as it
 * turned out, several had drifted onto the wrong line and stopped applying at all.
 *
 * **This is not a substitute for verifying a nonce.** Nothing here proves the request was
 * intended. Anything that *changes* state must still check a nonce and a capability in its
 * own handler; these methods are for deciding what to render.
 */
class WPCPM_Request {

	/**
	 * A slug-shaped argument, such as an outcome flag.
	 *
	 * @param string $name     Query argument name.
	 * @param string $fallback Value when the argument is absent.
	 * @return string
	 */
	public static function key( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; see the class docblock.
		if ( ! isset( $_GET[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		return sanitize_key( wp_unslash( $_GET[ $name ] ) );
	}

	/**
	 * A free-text argument, such as a date or an Airtable record ID.
	 *
	 * The caller still validates the shape - `sanitize_text_field()` only guarantees this
	 * is a harmless string, never that it is a date or a record that exists.
	 *
	 * @param string $name     Query argument name.
	 * @param string $fallback Value when the argument is absent.
	 * @return string
	 */
	public static function text( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; see the class docblock.
		if ( ! isset( $_GET[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		return sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
	}

	/**
	 * A query argument kept exactly as given: unslashed, valid UTF-8, control characters dropped,
	 * and never trimmed.
	 *
	 * For an Airtable column name naming the question being edited. A column name is the
	 * question's key, verbatim, and an Airtable name can end in a space (the design's 4.2):
	 * `text()` would trim it and the question would not be found. Safe because every caller
	 * matches the value against the columns the track holds and prints it escaped.
	 *
	 * @param string $name     Query argument name.
	 * @param string $fallback Value when the argument is absent.
	 * @return string
	 */
	public static function exact( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; see the class docblock.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below without touching the characters a name is made of.
		return self::clean( wp_unslash( $_GET[ $name ] ) );
	}

	/**
	 * A positive integer argument, such as a user ID being inspected.
	 *
	 * Returns 0 when absent or not a number, which every caller already treats as "no
	 * selection" - so there is no separate absent-versus-zero case to handle. An array is
	 * not a number either: `absint()` casts a non-empty array to 1, so without the scalar
	 * check `?wpcpm_export_student_id[]=x` named user 1 while this docblock said 0.
	 *
	 * @param string $name Query argument name.
	 * @return int
	 */
	public static function id( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; see the class docblock.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		return absint( wp_unslash( $_GET[ $name ] ) );
	}

	/**
	 * A ticked list sent by GET, as account IDs: whole positive numbers, each once, in the order sent.
	 *
	 * The checkboxes of a list form, which core's own lists send to their screen by GET, so they
	 * arrive in the query string, where `posted_list()` never looks. A value that is not a whole
	 * positive number as written (a word, a sign, a leading zero, a space, a number too long to hold)
	 * is dropped rather than read as some other account, and so is a field that is not a list.
	 *
	 * Same standing as the rest of this class: the handler has already checked the nonce and the
	 * capability, and every ID is still matched against the accounts the site holds.
	 *
	 * @param string $name Query argument name, without the brackets.
	 * @return int[]
	 */
	public static function ids( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_GET[ $name ] ) || ! is_array( $_GET[ $name ] ) ) {
			return array();
		}

		$ids = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; each value is kept only if it is a whole number as written.
		foreach ( wp_unslash( $_GET[ $name ] ) as $value ) {
			if ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value ) {
				$ids[ (int) $value ] = true;
			}
		}

		return array_keys( $ids );
	}

	/**
	 * A ticked list sent by GET, each value kept only when the whole of it matches a pattern: the
	 * query-string twin of `posted_list()`.
	 *
	 * The checkboxes of a list form, which core's own lists send to their screen by GET, holding
	 * what `ids()` cannot read: record IDs rather than account IDs, such as the Airtable records a
	 * list shows for what has no account yet. `ids()` keeps whole numbers alone and `key()`
	 * lowercases, and an Airtable record ID is letters and digits whose case is part of it. Nothing
	 * is cleaned into something else, as in `posted_list()`: a value a sanitizer repaired could look
	 * up a different record from the one that was ticked, so a value that does not match is dropped,
	 * and so are a field that is not a list, a value that is not a string and a repeat.
	 *
	 * Same standing as the rest of this class: the handler has already checked the nonce and the
	 * capability, and what this returns is still matched against what the site holds.
	 *
	 * @param string $name    Query argument name, without the brackets.
	 * @param string $pattern A regular expression; a value is kept only when what it matches is the
	 *                        whole value, whatever its anchors.
	 * @return string[] The matching values, each once, in the order sent.
	 */
	public static function list( $name, $pattern ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_GET[ $name ] ) || ! is_array( $_GET[ $name ] ) ) {
			return array();
		}

		$values = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; each value is kept only if the pattern matches it whole.
		foreach ( wp_unslash( $_GET[ $name ] ) as $value ) {
			// The match has to be the whole value: a `$` without the `D` modifier matches before a
			// trailing newline too, as Airtable's record rule is written, and an unanchored pattern
			// matches inside a longer value.
			if ( is_string( $value ) && 1 === preg_match( $pattern, $value, $matched ) && $matched[0] === $value ) {
				$values[ $value ] = true;
			}
		}

		// array_keys() hands back a key of decimal digits alone as an integer, so each is cast back to the string that was sent.
		return array_map( 'strval', array_keys( $values ) );
	}

	/**
	 * Whether a login actually asked to be sent somewhere in particular.
	 *
	 * `login_redirect` hands over a `$requested_redirect_to`, and the obvious reading - "if
	 * it is not empty, the visitor asked for somewhere, so honor it" - is wrong. Core's
	 * login form carries a hidden `redirect_to` field, and when the visitor did not ask for
	 * anywhere its value is `admin_url()`. So *every* ordinary login arrives looking like an
	 * explicit request for the admin dashboard, and a filter that steps aside for a non-empty
	 * value steps aside always.
	 *
	 * The admin root therefore counts as "nothing was asked for". Anything else - a gated
	 * page somebody was bounced off, a specific admin screen - is a real request and is
	 * honored, which is what the guard was for in the first place.
	 *
	 * @param string $requested The `$requested_redirect_to` passed to `login_redirect`.
	 * @return bool
	 */
	public static function is_explicit_redirect( $requested ) {
		$requested = trim( (string) $requested );

		if ( '' === $requested ) {
			return false;
		}

		// Compared without a trailing slash, and against the network's admin too: on
		// multisite the form's default can be either.
		$roots = array( untrailingslashit( admin_url() ) );

		if ( is_multisite() ) {
			$roots[] = untrailingslashit( network_admin_url() );
		}

		return ! in_array( untrailingslashit( $requested ), $roots, true );
	}

	/**
	 * Where a handler sends a press back to: the page the form was posted from, as
	 * `wp_get_referer()` reads it, or the first of the fallbacks that is not empty, or '' when none
	 * is.
	 *
	 * `wp_get_referer()` answers only an address on this site, and false for a request that names
	 * none or another site's. The caller still redirects through `wp_safe_redirect()`.
	 *
	 * @param string ...$fallbacks Where to go back to when the request names no page, best first.
	 * @return string
	 */
	public static function back( ...$fallbacks ) {
		$back = wp_get_referer();

		if ( $back ) {
			return (string) $back;
		}

		foreach ( $fallbacks as $fallback ) {
			if ( '' !== (string) $fallback ) {
				return (string) $fallback;
			}
		}

		return '';
	}

	/**
	 * A slug-shaped argument from a posted form.
	 *
	 * The counterpart to `key()`, and needed for the same reason `posted_id()` is: a form
	 * that posts to `admin-post.php` puts its fields in `$_POST`, and reading `$_GET` for one
	 * of them does not fail - it silently returns the fallback, so the feature works and
	 * quietly does the wrong thing. That is exactly how the sample-invitation control came to
	 * send the student template whichever button was pressed.
	 *
	 * Only for reading view state inside a handler that has already verified its nonce and
	 * capability. It does not verify anything itself.
	 *
	 * @param string $name     Field name.
	 * @param string $fallback Value when the field is absent.
	 * @return string
	 */
	public static function posted_key( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return sanitize_key( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * A positive integer from a posted form.
	 *
	 * For two readings inside a handler. View state read back off a form - which student a
	 * manager was looking at when they saved - once the handler has verified its nonce and
	 * capability. And the record or account a form's nonce is keyed to, read before the nonce is
	 * checked so the check can name it (`check_admin_referer( ACTION . '_' . $id )`): nothing is
	 * done with it until the nonce has passed, and what is read is a whole number or 0, never the
	 * field as posted. It does not verify anything itself. Like `id()`, an array is 0, not the 1
	 * that `absint()` would make of it.
	 *
	 * @param string $name Field name.
	 * @return int
	 */
	public static function posted_id( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before it acts on the value, which may be what the nonce is keyed to.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return absint( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Free text from a posted form.
	 *
	 * The counterpart to `text()`, for a filter that has to survive the round trip through
	 * `admin-post.php` - which sees the form's fields and not the query string of the screen the
	 * form was on. `sanitize_key()` would not do: an institution's name has spaces, capitals and
	 * punctuation in it.
	 *
	 * Same standing as the rest of this class: it says what was posted, and proves nothing. The
	 * handler has already checked the nonce and the capability, and whatever this returns is
	 * matched against values the site itself holds rather than trusted.
	 *
	 * @param string      $name     Field name.
	 * @param string|null $fallback Returned when the field is absent; null tells an absent field from an
	 *                              empty one.
	 * @return string|null Null only when the field is absent and the fallback is null.
	 * @phpstan-return ($fallback is null ? string|null : string)
	 */
	public static function posted_text( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) );
	}

	/**
	 * A posted value that is allowed to have lines in it.
	 *
	 * **`posted_text()` strips newlines, and for a pasted list that is the whole value.**
	 * `sanitize_text_field()` collapses every run of whitespace, so a CSV pasted into a
	 * textarea arrives as one line: the header becomes the first cell and the first student's
	 * name joins it, which the import then refuses for having no email column. It cost a live
	 * import to find, because every test fed the parser a string directly and never came
	 * through the request at all.
	 *
	 * `sanitize_textarea_field()` is the same cleaning with the line breaks left alone.
	 *
	 * @param string      $name     Key in `$_POST`.
	 * @param string|null $fallback Returned when the key is absent or not a scalar; null tells an absent field from an empty one.
	 * @return string|null Null only when the field is absent and the fallback is null.
	 * @phpstan-return ($fallback is null ? string|null : string)
	 */
	public static function posted_lines( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return trim( sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) );
	}

	/**
	 * A posted value as it was typed: unslashed, and not cleaned, trimmed or folded at all.
	 *
	 * `posted_text()` and `posted_lines()` hand back what the cleaner kept, and whether the cleaner
	 * took words away can only be told from what was typed. So this is for four jobs and no other:
	 * `WPCPM_Typed_Text::cleaner_loses()`, which asks that of the typing; the typing a refused form
	 * keeps for the one time it is drawn again (`WPCPM_Typed_Text::keep()`); a note's length
	 * against its limit, counted as its box counts (`WPCPM_Typed_Text::box_length()`), since the
	 * cleaner writes some characters longer than they were typed; and the text of an email, its
	 * subject and body, which its editor stores as typed. What it returns is never printed
	 * unescaped: a kept typing is drawn back through `esc_textarea()` or `esc_attr()`. A form's
	 * value is otherwise stored from the cleaning readers; a note's own class checks the words
	 * before it keeps them.
	 *
	 * Same standing as the rest of this class: the handler has already checked the nonce and the
	 * capability.
	 *
	 * @param string      $name     Key in the posted fields.
	 * @param string|null $fallback Returned when the key is absent or not a scalar.
	 * @return string|null The value; the fallback when the key is absent or not a scalar (null when null was given).
	 */
	public static function posted_raw( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; read for the loss check, the kept typing and a note's words, which the notes class checks and keeps; never printed unescaped.
		return (string) wp_unslash( $_POST[ $name ] );
	}

	/**
	 * A posted value kept as typed: unslashed, valid UTF-8, control characters dropped, trimmed.
	 *
	 * No tag stripping and no percent-decoding or stripping, because this is for a value that
	 * is a code, not text: a coupon code or a checkout link with `%20` in its query. Core's
	 * sanitize_text_field() removes every percent-encoded character, which silently corrupts
	 * such a value (final review of Phase S2, finding 1). Safe because every caller escapes the
	 * value on output and never prints it raw.
	 *
	 * @param string      $name     Key in the posted fields.
	 * @param string|null $fallback Fallback when the key is absent; null tells an absent field from an empty one.
	 * @return string|null Null only when the field is absent and the fallback is null.
	 * @phpstan-return ($fallback is null ? string|null : string)
	 */
	public static function posted_verbatim( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below without touching the characters a code is made of.
		return trim( self::clean( wp_unslash( $_POST[ $name ] ) ) );
	}

	/**
	 * A posted value kept exactly as typed: the cleaning of posted_verbatim(), and no trim.
	 *
	 * For an Airtable column name. A question is keyed by its column name, verbatim, and an
	 * Airtable name can end in a space (the design's 4.2): the base's own `Company ` does. Every
	 * other reader here trims, and a column typed with its space would silently become a
	 * different column. Safe for the same reason as posted_verbatim(): the value is matched
	 * against what the site holds and escaped on output.
	 *
	 * @param string      $name     Key in the posted fields.
	 * @param string|null $fallback Fallback when the key is absent; null tells an absent key from an empty one.
	 * @return string|null The value, or the fallback.
	 * @phpstan-return ($fallback is null ? string|null : string)
	 */
	public static function posted_exact( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below without touching the characters a name is made of.
		return self::clean( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Valid UTF-8 with control characters dropped, and nothing else touched: how `exact()` and `posted_exact()` read a
	 * name, so a name the site makes is cleaned the same way, or no address could lead to it.
	 *
	 * @param mixed $value An unslashed scalar.
	 * @return string
	 */
	public static function clean( $value ) {
		$value = wp_check_invalid_utf8( (string) $value );

		return (string) preg_replace( '/[^\P{C}\n\r\t]+/u', '', (string) $value );
	}

	/**
	 * The lines variant of posted_verbatim(): line breaks kept.
	 *
	 * Each line is trimmed, empty lines are dropped and the rest are joined back with "\n" -
	 * the contract posted_lines() has, so a caller that parses a pasted list can swap one for
	 * the other and only the character-level cleaning changes.
	 *
	 * @param string $name     Key in the posted fields.
	 * @param string $fallback Fallback when the key is absent.
	 * @return string
	 */
	public static function posted_verbatim_lines( $name, $fallback = '' ) {
		$value = self::posted_verbatim( $name, $fallback );

		if ( $value === $fallback ) {
			return $fallback;
		}

		$lines = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * A posted list, each value kept only when the whole of it matches a pattern.
	 *
	 * The checkbox lists a form posts as `name[]`. Nothing is cleaned into something else: the
	 * values are keys and record IDs a handler looks up, and a value a sanitizer repaired could look
	 * up a different row from the one that was ticked, so a value that does not match is dropped.
	 * A field that is not a list, a value that is not a string and a repeat are dropped too.
	 *
	 * Same standing as the rest of this class: the handler has already checked the nonce and the
	 * capability, and what this returns is still matched against what the site holds.
	 *
	 * @param string $name    Field name, without the brackets.
	 * @param string $pattern A regular expression each value must match in full, anchored.
	 * @return string[] The matching values, each once, in the order posted.
	 */
	public static function posted_list( $name, $pattern ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller's handler verifies the nonce before reaching here.
		if ( ! isset( $_POST[ $name ] ) || ! is_array( $_POST[ $name ] ) ) {
			return array();
		}

		$values = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; each value is kept only if the pattern matches it whole.
		foreach ( wp_unslash( $_POST[ $name ] ) as $value ) {
			if ( is_string( $value ) && 1 === preg_match( $pattern, $value ) ) {
				$values[ $value ] = true;
			}
		}

		// array_keys() hands back a key of decimal digits alone as an integer, so each is cast back to the string that was posted.
		return array_map( 'strval', array_keys( $values ) );
	}

	/*
	 * A question the server can ask (Scan release 2, SPA-26)
	 * --------------------------------------------------------------------
	 *
	 * A press that cannot be taken back carries its question in `data-wpcpm-confirm`, and
	 * assets/js/forms.js asks it with `window.confirm()` before the form posts. With the script not
	 * loaded (scripts off, a script that failed, a page cached without it) nothing asked, and the press
	 * acted at once. Now forms.js, on a yes, adds the hidden field `CONFIRMED` to the form before it
	 * posts, and the handler of a guarded press calls `ask_first()` once its own checks have passed:
	 *
	 * - with the mark posted, `ask_first()` returns and the handler goes on, as it did before;
	 * - without it, `ask_first()` checks the first request's nonce, then prints the question on a page
	 *   of its own, the way WordPress asks "Do you really want to log out?": the question in words that
	 *   name the thing, one button that names the act and posts every field of the first request again
	 *   with the mark, and a link back. Nothing is done. The second request comes back to the same
	 *   handler, which checks its capability, its nonce and its state as always, and this time
	 *   `ask_first()` lets it through.
	 *
	 * **The mark is error prevention, not a permission.** Anybody can post it, so it proves only that
	 * somebody said yes to a question, never that they may do the thing. The capability and the nonce
	 * stay the guards, checked by the handler before `ask_first()` and again on the second request; a
	 * handler never skips either because the mark is there. A file input is not posted again, so a
	 * press that carries a file is not one to guard this way.
	 *
	 * Here rather than in a class of its own: the loader and uninstall.php keep one class list each,
	 * held in step by bin/test-roles.php, and this class is on both. The field's name is written twice,
	 * here and as `CONFIRMED_FIELD` in assets/js/forms.js: the script is registered in nine places,
	 * several of them in files another release holds, so neither a localized value nor a data attribute
	 * on every marked form could carry it. bin/test-confirm.php reads the script and pins the two to the
	 * same name.
	 */


	/**
	 * The hidden field forms.js adds on a yes to a press's question, and the question page posts (Scan release 2).
	 */
	const CONFIRMED = 'wpcpm_confirmed';

	/**
	 * Its value.
	 */
	const CONFIRMED_VALUE = '1';

	/**
	 * Whether this request says yes to its question: the mark is posted.
	 *
	 * @return bool
	 */
	public static function confirmed() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller has checked its nonce; the mark is a yes, never a permission.
		return isset( $_POST[ self::CONFIRMED ] ) && self::CONFIRMED_VALUE === sanitize_key( wp_unslash( $_POST[ self::CONFIRMED ] ) );
	}

	/**
	 * Go on when the mark is posted; else ask on a page of its own, and stop.
	 *
	 * Called by a handler after its capability, its nonce and its state are checked, and before it
	 * acts. `$args`:
	 * - `question` (required): the question, naming the thing and whom it reaches;
	 * - `button` (required): the act, as the button names it ("Delete for good");
	 * - `nonce_action` (required) and `nonce_name` (default `_wpnonce`): the first request's nonce,
	 *   checked again before the page is drawn, so the page is never drawn for a request that would
	 *   be refused;
	 * - `back`: where the link back goes; the page the press came from when not given;
	 * - `to`: where the button posts; admin-post.php when not given;
	 * - `keep`: a callable that keeps what the person typed, called once, just before the page is drawn. The link
	 *   back is a fresh load of the page the press came from, so a handler whose form carries typing keeps it
	 *   here, the way it keeps it for a refusal; it is never called for a press that goes through or is refused.
	 *
	 * @param array $args The question and the act.
	 */
	public static function ask_first( array $args ) {
		if ( self::confirmed() ) {
			return;
		}

		$args = self::question_args( $args );

		// The first nonce as the handlers' own nonce check reads it: the form's first, then the address's, so a
		// press from a link is asked too. The mark is read from the form alone (`confirmed()`).
		if ( isset( $_POST[ $args['nonce_name'] ] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST[ $args['nonce_name'] ] ) );
		} else {
			$nonce = isset( $_GET[ $args['nonce_name'] ] ) ? sanitize_text_field( wp_unslash( $_GET[ $args['nonce_name'] ] ) ) : '';
		}

		if ( ! wp_verify_nonce( $nonce, $args['nonce_action'] ) ) {
			wp_nonce_ays( $args['nonce_action'] );
		}

		// The address's fields and the form's, as WordPress reads a request: a press from a link carries its
		// fields in the address, and the question page posts them again in its form.
		$posted = array_merge( (array) wp_unslash( $_GET ), (array) wp_unslash( $_POST ) );

		// Nothing is done, but the link back must find the typing: kept now, by the handler's own means.
		if ( is_callable( $args['keep'] ) ) {
			call_user_func( $args['keep'] );
		}

		wp_die(
			self::question_page( $args, $posted ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- question_page() escapes every part it prints.
			esc_html__( 'Check before you go on', 'wpcredits-program-manager' ),
			array(
				'response'  => 200,
				'back_link' => false,
			)
		);
	}

	/**
	 * The question page's markup: the heading, the question, the form that posts the first request
	 * again with the mark, and the link back.
	 *
	 * The page loads none of the plugin's scripts, so the form brings its own once-guard: the few lines after it
	 * stop a second press while the first is on its way (a press here can send mail, and the page shows nothing
	 * while it does), and let the form go again when the page comes back from the browser's history. With scripts
	 * off the handler's own state check and lock are what stand.
	 *
	 * @param array $args   The question and the act, as `ask_first()` takes them.
	 * @param array $posted The first request's fields, unslashed.
	 * @return string
	 */
	public static function question_page( array $args, array $posted ) {
		$args = self::question_args( $args );

		unset( $posted[ self::CONFIRMED ] );

		return '<h1>' . esc_html__( 'Check before you go on', 'wpcredits-program-manager' ) . '</h1>'
			. '<p>' . esc_html( $args['question'] ) . '</p>'
			. '<form method="post" action="' . esc_url( $args['to'] ) . '">'
			. self::repost_fields( $posted, '' )
			. '<input type="hidden" name="' . esc_attr( self::CONFIRMED ) . '" value="' . esc_attr( self::CONFIRMED_VALUE ) . '" />'
			. '<p><button type="submit" class="button button-primary">' . esc_html( $args['button'] ) . '</button> '
			. '<a href="' . esc_url( $args['back'] ) . '">' . esc_html__( 'Go back without changing anything', 'wpcredits-program-manager' ) . '</a></p>'
			. '</form>'
			. "<script>( function () { var f = document.currentScript.previousElementSibling; if ( ! f || 'FORM' !== f.tagName ) { return; } f.addEventListener( 'submit', function ( e ) { if ( f.getAttribute( 'data-wpcpm-sent' ) ) { e.preventDefault(); return; } f.setAttribute( 'data-wpcpm-sent', '1' ); } ); window.addEventListener( 'pageshow', function () { f.removeAttribute( 'data-wpcpm-sent' ); } ); } )();</script>";
	}

	/**
	 * The arguments with their defaults.
	 *
	 * @param array $args As given.
	 * @return array
	 */
	private static function question_args( array $args ) {
		$args = array_merge(
			array(
				'question'     => '',
				'button'       => '',
				'nonce_action' => -1,
				'nonce_name'   => '_wpnonce',
				'back'         => '',
				'to'           => '',
				'keep'         => null,
			),
			$args
		);

		if ( '' === (string) $args['back'] ) {
			$referer      = wp_get_referer();
			$args['back'] = false !== $referer ? $referer : admin_url();
		}

		if ( '' === (string) $args['to'] ) {
			$args['to'] = admin_url( 'admin-post.php' );
		}

		return $args;
	}

	/**
	 * Every posted field as a hidden input, a list or a map under its name with its keys, so the
	 * second request posts what the first did.
	 *
	 * Written with `repost_attr()`, not `esc_attr()`: core's leaves an existing character reference alone, so a
	 * note typed as `R&amp;D` would be printed as it stands and come back from the browser as `R&D`.
	 *
	 * @param array  $values The fields.
	 * @param string $prefix The name they sit under, '' at the top.
	 * @return string
	 */
	private static function repost_fields( array $values, $prefix ) {
		$out = '';

		foreach ( $values as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';

			if ( is_array( $value ) ) {
				$out .= self::repost_fields( $value, $name );
			} elseif ( is_scalar( $value ) ) {
				$out .= '<input type="hidden" name="' . self::repost_attr( $name ) . '" value="' . self::repost_attr( (string) $value ) . '" />';
			}
		}

		return $out;
	}

	/**
	 * A posted name or value for an attribute, every special character encoded, an ampersand that already
	 * starts a character reference included, so the browser hands back exactly what was posted.
	 *
	 * @param string $text The name or the value, unslashed.
	 * @return string
	 */
	private static function repost_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
