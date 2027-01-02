<?php
/**
 * What a page asks for many times, worked out once in the request.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers worked out once in a request and given again while what they came from is the same.
 *
 * WordPress keeps an option's text and a post's fields for the rest of the request, but it turns an option's text into an array
 * again on every `get_option()` and puts a query together again on every `get_posts()`. For the schools' rosters and the list
 * of institutions that is a few hundred rows each time. One page of the Administrator Dashboard asked six hundred times, and a
 * mentor's list of 85 students forty thousand times.
 *
 * **What this request writes, it sees.** Each answer is kept with what it was worked out from, and given again only while that
 * is the same: an option's text as WordPress holds it (`option()`), the value WordPress moves at every write to a post or its
 * fields (`posts()`), or the very values it was made of (`made()`). So a nightly job or a command that writes and reads in one
 * process sees what it wrote, and nothing is kept between requests.
 *
 * **What another request writes meanwhile, it does not see**, as with WordPress's own copies. Where that matters, a writer under
 * a lock or a question asked afresh lets go of the answers of `posts()` (`forget_posts()`) and reads the database itself.
 *
 * Where that cannot be told, nothing is kept and the answer is worked out each time: a filter that answers for an option, an
 * option WordPress holds nothing about, no object cache at all, as in most suites.
 */
final class WPCPM_Read_Once {

	/**
	 * Option name => the text WordPress held (false: it knew the option is not there), and what was worked out from it.
	 *
	 * @var array
	 */
	private static $kept = array();

	/**
	 * `changed`, the value WordPress moves at every write to a post, and `answers`, what was worked out from the posts under it.
	 *
	 * @var array
	 */
	private static $posts = array(
		'changed' => '',
		'answers' => array(),
	);

	/**
	 * Name => `from`, the values something was made of, and `made`, the thing.
	 *
	 * @var array
	 */
	private static $made = array();

	/**
	 * What an option says, as `$shape` reads it.
	 *
	 * @param string   $name  Option name.
	 * @param callable $shape `function ( mixed $stored ): mixed`, given what `get_option()` answers, false for no option. Its
	 *                        answer may depend on nothing else, and is to be read, not changed: an array is a copy of its own,
	 *                        an object is not. One option is always read with the same one.
	 * @return mixed
	 */
	public static function option( $name, callable $shape ) {
		if ( self::is_filtered( $name ) ) {
			return $shape( get_option( $name ) );
		}

		$text = self::text( $name );

		if ( null !== $text && isset( self::$kept[ $name ] ) && self::$kept[ $name ]['text'] === $text ) {
			return self::$kept[ $name ]['value'];
		}

		// Looked at again after the reading: before the first one WordPress holds nothing yet.
		$value = $shape( get_option( $name ) );
		$text  = self::text( $name );

		if ( null === $text ) {
			unset( self::$kept[ $name ] );
		} else {
			self::$kept[ $name ] = array(
				'text'  => $text,
				'value' => $value,
			);
		}

		return $value;
	}

	/**
	 * What the posts and their fields say, worked out once while none of them is written.
	 *
	 * WordPress moves `wp_cache_get_last_changed( 'posts' )` whenever a post or its meta is written, so any write in this
	 * request makes the next question a new one. What another request writes is not seen, as it is not in WordPress's own copy
	 * of a query: a writer that has to know asks the database itself, past this (`forget_posts()`).
	 *
	 * @param string   $what A name for the question, with everything it was asked with.
	 * @param callable $make `function (): mixed`. Its answer may depend on posts and their meta alone.
	 * @return mixed
	 */
	public static function posts( $what, callable $make ) {
		$changed = function_exists( 'wp_cache_get_last_changed' ) ? (string) wp_cache_get_last_changed( 'posts' ) : '';

		if ( '' === $changed ) {
			return $make();
		}

		if ( self::$posts['changed'] !== $changed ) {
			self::$posts = array(
				'changed' => $changed,
				'answers' => array(),
			);
		}

		if ( array_key_exists( $what, self::$posts['answers'] ) ) {
			return self::$posts['answers'][ $what ];
		}

		$answer = $make();

		// Kept only if nothing was written while it was worked out and another question asked after that write.
		if ( self::$posts['changed'] === $changed ) {
			self::$posts['answers'][ $what ] = $answer;
		}

		return $answer;
	}

	/**
	 * Give `posts()` the answers a reading of many posts has found on its way, so none of them is looked for one by one.
	 *
	 * @param array  $answers Name of a question => its answer. One that has an answer already keeps it.
	 * @param string $changed `wp_cache_get_last_changed( 'posts' )` as it was before the reading began: nothing is taken from a
	 *                        reading a write came after.
	 */
	public static function posts_found( array $answers, $changed ) {
		if ( '' === (string) $changed || (string) wp_cache_get_last_changed( 'posts' ) !== (string) $changed ) {
			return;
		}

		if ( self::$posts['changed'] !== (string) $changed ) {
			self::$posts = array(
				'changed' => (string) $changed,
				'answers' => array(),
			);
		}

		self::$posts['answers'] += $answers;
	}

	/**
	 * Let go of every answer of `posts()`, for a writer that lets go of WordPress's own copy of a post.
	 */
	public static function forget_posts() {
		self::$posts['answers'] = array();
	}

	/**
	 * Something made of other values, made once while they are the same.
	 *
	 * @param string   $what A name for it, with everything it was asked with.
	 * @param array    $from Every value it is made of. Comparing them costs next to nothing while they are the same arrays.
	 * @param callable $make `function (): mixed`. Its answer may depend on those values alone.
	 * @return mixed
	 */
	public static function made( $what, array $from, callable $make ) {
		if ( ! isset( self::$made[ $what ] ) || self::$made[ $what ]['from'] !== $from ) {
			self::$made[ $what ] = array(
				'from' => $from,
				'made' => $make(),
			);
		}

		return self::$made[ $what ]['made'];
	}

	/**
	 * Whether something answers for the option in WordPress's place.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function is_filtered( $name ) {
		return function_exists( 'has_filter' ) && ( has_filter( 'pre_option_' . $name ) || has_filter( 'pre_option' ) || has_filter( 'option_' . $name ) || has_filter( 'default_option_' . $name ) );
	}

	/**
	 * What WordPress holds for an option in this request, looked for where `get_option()` looks: among the options loaded at
	 * the start, then by its own name, then among the ones it knows are not there.
	 *
	 * @param string $name Option name.
	 * @return string|false|null Its text, false for an option that is not there, null while nothing is held about it.
	 */
	private static function text( $name ) {
		if ( ! function_exists( 'wp_cache_get' ) ) {
			return null;
		}

		$loaded = wp_cache_get( 'alloptions', 'options' );
		$text   = is_array( $loaded ) && isset( $loaded[ $name ] ) ? $loaded[ $name ] : wp_cache_get( $name, 'options' );

		if ( false === $text ) {
			$missing = wp_cache_get( 'notoptions', 'options' );

			return is_array( $missing ) && isset( $missing[ $name ] ) ? false : null;
		}

		return is_string( $text ) ? $text : null;
	}
}
