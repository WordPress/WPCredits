<?php
/**
 * The language a signed-in person or visitor reads the site in.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Participant pages in the reader's chosen language (1.123.73, extended for every visitor).
 *
 * WordPress keeps a language with every account and reads wp-admin in it, but draws the site's own
 * pages in the site's language whoever is looking. Students, mentors, and signed-out visitors read
 * the front end rather than wp-admin, so this class supplies both halves of their language choice.
 *
 * **The pages follow the reader.** `follow()` answers WordPress's question of which language a
 * request is in (`pre_determine_locale`) with the signed-in person's account locale, or, when
 * nobody is signed in, with the visitor's cookie locale when it names an offered catalog. That
 * applies on the site's pages, `admin-ajax.php`, `admin-post.php`, and REST requests; wp-admin
 * screens, scheduled jobs, and WP-CLI stay WordPress's. A signed-in account's own choice always
 * wins and the cookie is not read for it.
 *
 * **WordPress's own files for a language are not needed** (1.123.128). It switches an email to a
 * language, and draws a page from right to left, only when its own translation of itself is on the
 * server, and this site had none on the day the plugin's first languages arrived. `offer()` tells
 * its switcher of the plugin's languages, and `direction()` answers for the ones written from right
 * to left. With those files there, both stand aside. What they still bring is WordPress's own
 * words, the names of the months among them, which stay in English without them.
 *
 * **A place to choose.** `picker()` is a small switcher beside the reader's name at the top of every page: the flag
 * and the name of the language being read, which opens a short list (the owner, 11 November 2026: "a subtle language
 * switcher flag", not a form with a list and a button). It is printed once on a page: by the theme's header, through
 * the `wpcpm/language` block, or by the dashboards' own top bar (`WPCPM_Dashboard_Frame`), and at the top of a
 * dashboard while the theme draws neither. It is a `details` element holding a form of buttons, so it opens, closes and
 * saves with no script. A signed-in reader's choice is kept where WordPress keeps it, the account's own `locale`; a
 * visitor's in the `wordpress_wpcpm_language` cookie, with no nonce, as the header stands on cached pages, and choosing
 * the site's language takes the cookie away. `adopt_cookie()` gives a visitor's choice to the account they sign up for.
 *
 * Only a language this plugin has a translation for is offered, and only such a language is
 * followed: the catalogs in `languages/` are the list. A language whose catalog a release took out
 * (it fell under the mark the download step sets) goes back to the site's language by itself, so
 * nobody is left on a page that is half English because of a choice they made months ago. With no
 * catalog at all the switcher prints nothing.
 *
 * The sentences a catalog does not hold stay in English: translators are given what students and
 * mentors read (`bin/translators-pot.php`), not the whole plugin. So most of the Administrator
 * Dashboard stays in English whatever an Administrator chooses.
 */
final class WPCPM_Language {

	/** The form's action, and its signed-in nonce's. */
	const ACTION = 'wpcpm_language';

	/** The posted field: a locale, or '' for the site's language. */
	const FIELD = 'wpcpm_language';

	/** Where WordPress keeps an account's language. */
	const META = 'locale';

	/** The cookie that holds a signed-out visitor's offered locale. */
	const COOKIE = 'wordpress_wpcpm_language';

	/** The switcher's id. */
	const ANCHOR = 'wpcpm-language';

	/** The header block's name. */
	const BLOCK = 'wpcpm/language';

	/** The switcher's stylesheet handle. */
	const STYLE = 'wpcpm-language';

	/** Where readers can help translate the site. */
	const TRANSLATE_URL = 'https://translate.wordpress.org/projects/meta/credits/';

	/**
	 * The country whose flag stands for a language WordPress names without one (`ja`). Only where
	 * one country is beyond argument; any other language is listed by its name alone.
	 */
	const COUNTRIES = array(
		'el' => 'GR',
		'et' => 'EE',
		'fi' => 'FI',
		'hr' => 'HR',
		'id' => 'ID',
		'ja' => 'JP',
		'lo' => 'LA',
		'lv' => 'LV',
		'sq' => 'AL',
		'th' => 'TH',
		'uk' => 'UA',
		'vi' => 'VN',
	);

	/**
	 * The languages written from right to left, by the code before the country. The writing
	 * decides, not the place: `ug` is Uyghur in Arabic letters, as WordPress's own translation is.
	 */
	const RIGHT_TO_LEFT = array( 'ar', 'arq', 'ary', 'azb', 'bcc', 'ckb', 'dv', 'fa', 'haz', 'he', 'nqo', 'ps', 'sd', 'skr', 'syr', 'ug', 'ur', 'yi' );

	/** The one element a flag is printed in, and its two attributes. */
	const FLAG_TAGS = array(
		'span' => array(
			'class'       => true,
			'aria-hidden' => true,
		),
	);

	/**
	 * The locales a catalog was found for, read once a request.
	 *
	 * @var string[]|null
	 */
	private static $catalogs = null;

	/**
	 * Whether the switcher has already printed on this request.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Optional cookie writer for offline tests; null calls PHP's `setcookie()`.
	 *
	 * @var callable|null
	 */
	private static $cookie_writer = null; // @phpstan-ignore property.unusedType (A test sets it by reflection.)

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'pre_determine_locale', array( __CLASS__, 'follow' ) );
		add_filter( 'gettext_with_context_default', array( __CLASS__, 'direction' ), 10, 3 );
		// WordPress makes its language switcher between these two moments, and reads the list of
		// languages for it then. Told at any other time, that list is a choice on the sign-in page
		// and on every profile, which nobody asked for.
		add_action( 'setup_theme', array( __CLASS__, 'offer' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'stop_offering' ), 0 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'user_register', array( __CLASS__, 'adopt_cookie' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register (but do not enqueue) the switcher's stylesheet.
	 */
	public static function register_assets() {
		if ( function_exists( 'wp_style_is' ) && ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/language.css',
				array(),
				WPCPM_VERSION
			);
		}
	}

	/**
	 * Register and enqueue the switcher's stylesheet.
	 */
	public static function enqueue_style() {
		self::register_assets();

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( self::STYLE );
		}
	}

	/**
	 * Register the server-rendered `wpcpm/language` header block and its stylesheet.
	 */
	public static function register_block() {
		self::register_assets();

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/language';

		if ( ! function_exists( 'register_block_type' ) || ! file_exists( $block_dir . '/block.json' ) ) {
			return;
		}

		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Block render callback for `wpcpm/language`.
	 *
	 * @return string
	 */
	public static function render_block() {
		ob_start();
		self::picker( null, 'wpcpm-language--menu' );
		return (string) ob_get_clean();
	}

	/**
	 * The language of a request: the signed-in person's own account locale, or a signed-out
	 * visitor's offered cookie locale.
	 *
	 * Applies on the site's pages, `admin-ajax.php`, `admin-post.php`, and REST requests.
	 * wp-admin screens, scheduled jobs, and WP-CLI stay WordPress's. A signed-in account's own
	 * choice always wins and the cookie is not read for it.
	 *
	 * While WordPress has switched to another language, as it does to write an email in its reader's,
	 * the answer is WordPress's too: this one would bring back the language of whoever pressed the
	 * button, and a student's email would arrive in their mentor's.
	 *
	 * @param string|null $locale What an earlier filter decided, or null.
	 * @return string|null
	 */
	public static function follow( $locale ) {
		if ( null !== $locale && '' !== $locale ) {
			return $locale;
		}

		// While no language ships, nothing here may change a request: do not even ask who is signed in.
		if ( ! self::catalogs() ) {
			return $locale;
		}

		// Asked before the plugins have loaded, WordPress cannot say who is signed in yet.
		if ( ! did_action( 'plugins_loaded' ) || ! function_exists( 'is_user_logged_in' ) ) {
			return $locale;
		}

		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $locale;
		}

		if ( is_admin() && ! self::is_front_admin_endpoint() ) {
			return $locale;
		}

		// WordPress's login page has a list of languages of its own, and what is chosen in it stands there.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether a language was asked for.
		if ( function_exists( 'is_login' ) && is_login() && ( ! empty( $_GET['wp_lang'] ) || ! empty( $_COOKIE['wp_lang'] ) ) ) {
			return $locale;
		}

		// The switcher is made after the plugins have loaded, and asking before it is there is an error.
		if ( ! empty( $GLOBALS['wp_locale_switcher'] ) && is_locale_switched() ) {
			return $locale;
		}

		if ( is_user_logged_in() ) {
			$own = self::chosen( get_current_user_id() );

			return '' !== $own ? $own : $locale;
		}

		$cookie = self::cookie_locale();

		return '' !== $cookie ? $cookie : $locale;
	}

	/**
	 * Whether an `is_admin()` request is `admin-ajax.php` or `admin-post.php` rather than a
	 * wp-admin screen.
	 *
	 * @return bool
	 */
	private static function is_front_admin_endpoint() {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		global $pagenow;

		if ( ! empty( $pagenow ) ) {
			return 'admin-post.php' === $pagenow;
		}

		// Before vars.php sets $pagenow, fall back to the running script name.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared strictly against a fixed filename, never stored or echoed.
		$script = isset( $_SERVER['SCRIPT_NAME'] ) && is_string( $_SERVER['SCRIPT_NAME'] ) ? basename( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';

		return 'admin-post.php' === $script;
	}

	/**
	 * Words the site keeps, in the site's language whoever is signed in.
	 *
	 * A history row is written by a student's or a mentor's own click and read by an Administrator, so
	 * its sentence is not in the language of the page it was written from.
	 *
	 * @param callable $words Answers the sentence.
	 * @return string
	 */
	public static function for_the_record( callable $words ) {
		$switched = function_exists( 'switch_to_locale' ) && determine_locale() !== self::site_locale() && switch_to_locale( self::site_locale() );

		try {
			return (string) call_user_func( $words );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * The site's own language, also while WordPress has switched to another: `get_locale()` then
	 * answers the other one, and only what it read first, which it keeps, is still the site's.
	 *
	 * @return string
	 */
	public static function site_locale() {
		$answer = empty( $GLOBALS['locale'] ) ? get_locale() : '';

		return (string) ( empty( $GLOBALS['locale'] ) ? $answer : $GLOBALS['locale'] );
	}

	/**
	 * Tell WordPress, as it makes its language switcher, that the plugin's languages can be switched to.
	 */
	public static function offer() {
		add_filter( 'get_available_languages', array( __CLASS__, 'with_catalogs' ) );
	}

	/**
	 * The switcher is made: the list goes back to being WordPress's own.
	 */
	public static function stop_offering() {
		remove_filter( 'get_available_languages', array( __CLASS__, 'with_catalogs' ) );
	}

	/**
	 * A list of languages with the plugin's added, and the site's own, each once: with the site's
	 * missing, an email could not go back to it from its sender's.
	 *
	 * @param string[] $languages The languages WordPress has its own files for.
	 * @return string[]
	 */
	public static function with_catalogs( $languages ) {
		return array_values( array_unique( array_merge( (array) $languages, self::catalogs(), array( self::site_locale() ) ) ) );
	}

	/**
	 * Which way a page is written, when WordPress has no files of its own to say it.
	 *
	 * WordPress asks for it as a translation: the word "ltr", which its translation into a language
	 * written from right to left turns into "rtl". Without that translation every language is left to
	 * right, Persian included. wp-admin is left alone: with no such files it is in English.
	 *
	 * @param string $translation What WordPress's own translation says.
	 * @param string $text        The word asked about.
	 * @param string $context     What it is asked as.
	 * @return string
	 */
	public static function direction( $translation, $text, $context ) {
		if ( 'ltr' !== $text || 'text direction' !== $context || 'ltr' !== $translation || is_admin() ) {
			return $translation;
		}

		$locale = determine_locale();

		return in_array( $locale, self::catalogs(), true ) && self::is_right_to_left( $locale ) ? 'rtl' : $translation;
	}

	/**
	 * Whether a language is written from right to left.
	 *
	 * @param string $locale A WordPress locale.
	 * @return bool
	 */
	public static function is_right_to_left( $locale ) {
		return in_array( self::language_of( $locale ), self::RIGHT_TO_LEFT, true );
	}

	/**
	 * The language an account chose, when it is still one that is offered; '' for the site's.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	public static function chosen( $user_id ) {
		$own = (string) get_user_meta( (int) $user_id, self::META, true );

		return '' !== $own && in_array( $own, self::catalogs(), true ) ? $own : '';
	}

	/**
	 * The language a signed-out visitor's cookie names, when it is one that is offered; '' otherwise.
	 *
	 * @return string
	 */
	public static function cookie_locale() {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) || ! is_scalar( $_COOKIE[ self::COOKIE ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Matched strictly against the offered catalogs below, never stored or printed raw.
		$value = (string) wp_unslash( $_COOKIE[ self::COOKIE ] );

		return '' !== $value && in_array( $value, self::catalogs(), true ) ? $value : '';
	}

	/**
	 * Copy a visitor's offered language cookie onto the account they just registered for
	 * themselves.
	 *
	 * Only runs on self-signup (nobody signed in at that moment) and never overwrites an existing
	 * `locale` meta value. Accounts created by a signed-in Administrator or an import are untouched.
	 *
	 * @param int $user_id The newly registered account's ID.
	 */
	public static function adopt_cookie( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 || is_user_logged_in() ) {
			return;
		}

		if ( '' !== (string) get_user_meta( $user_id, self::META, true ) ) {
			return;
		}

		$cookie = self::cookie_locale();

		if ( '' === $cookie ) {
			return;
		}

		update_user_meta( $user_id, self::META, $cookie );
	}

	/**
	 * The locales this plugin has a translation for: the catalogs in its languages folder.
	 *
	 * @return string[]
	 */
	public static function catalogs() {
		if ( null === self::$catalogs ) {
			self::$catalogs = self::locales_of( (array) glob( WPCPM_PLUGIN_DIR . 'languages/wpcredits-program-manager-*.mo' ) );
		}

		return self::$catalogs;
	}

	/**
	 * The locales a list of catalog paths names, sorted, each once.
	 *
	 * @param string[] $paths Paths or file names.
	 * @return string[]
	 */
	public static function locales_of( array $paths ) {
		$locales = array();

		foreach ( $paths as $path ) {
			if ( preg_match( '/^wpcredits-program-manager-([A-Za-z0-9_]+)\.mo$/', basename( (string) $path ), $m ) && 'en_US' !== $m[1] ) {
				$locales[ $m[1] ] = true;
			}
		}

		$locales = array_keys( $locales );
		sort( $locales );

		return $locales;
	}

	/**
	 * A language's name in that language, as a reader looking for theirs would know it.
	 *
	 * PHP's own list of languages (the intl extension) when the server has it, and the locale's code
	 * when it has not or does not know the language: a code is still a choice a person can make.
	 * The country is added only when asked for, which the form does when two of its languages would
	 * otherwise read the same (Portuguese of Brazil and of Portugal).
	 *
	 * @param string $locale  A WordPress locale, `pl_PL`.
	 * @param bool   $country Whether to say the country as well.
	 * @return string
	 */
	public static function name( $locale, $country = false ) {
		$locale = (string) $locale;
		$name   = '';

		if ( class_exists( 'Locale' ) ) {
			// A formal or informal variant (`de_DE_formal`) is the same language to PHP.
			$tag  = (string) preg_replace( '/_(formal|informal)$/', '', $locale );
			$name = (string) ( $country ? Locale::getDisplayName( $tag, $tag ) : Locale::getDisplayLanguage( $tag, $tag ) );

			// PHP answers an unknown language with the code it was given.
			if ( in_array( strtolower( $name ), array( strtolower( $tag ), self::language_of( $locale ) ), true ) ) {
				$name = '';
			}
		}

		if ( '' === $name ) {
			return $locale;
		}

		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name );
	}

	/**
	 * The language part of a locale: `pt` of `pt_BR`.
	 *
	 * @param string $locale A WordPress locale.
	 * @return string
	 */
	public static function language_of( $locale ) {
		return strtolower( (string) strtok( (string) $locale, '_' ) );
	}

	/**
	 * The flag of a locale's country, as the two letters every system draws as a flag or, where it
	 * draws none (Windows), prints as the country's code. '' for a language with no one country.
	 *
	 * @param string $locale A WordPress locale.
	 * @return string
	 */
	public static function flag( $locale ) {
		$country = '';

		if ( preg_match( '/^[a-z]{2,3}_([A-Z]{2})(_|$)/', (string) $locale, $m ) ) {
			$country = $m[1];
		} elseif ( isset( self::COUNTRIES[ (string) $locale ] ) ) {
			$country = self::COUNTRIES[ (string) $locale ];
		}

		if ( '' === $country ) {
			return '';
		}

		// A flag is its country's two letters, each as a regional indicator: U+1F1E6 is A.
		$flag = '';

		foreach ( str_split( $country ) as $letter ) {
			$flag .= '&#' . ( 0x1F1E6 + ord( $letter ) - ord( 'A' ) ) . ';';
		}

		return html_entity_decode( $flag, ENT_NOQUOTES, 'UTF-8' );
	}

	/**
	 * What the form lists: the site's own language first, as '', then each catalog, every one
	 * named in itself.
	 *
	 * @param string   $site     The site's locale.
	 * @param string[] $catalogs The locales offered.
	 * @return array<string,array{name:string,lang:string,flag:string}> Keyed by the value the form posts.
	 */
	public static function choices( $site, array $catalogs ) {
		$locales = array_merge( array( (string) $site ), array_values( array_diff( $catalogs, array( (string) $site ) ) ) );
		$shared  = array_count_values( array_map( array( __CLASS__, 'language_of' ), $locales ) );
		$choices = array();

		foreach ( $locales as $index => $locale ) {
			$choices[ 0 === $index ? '' : $locale ] = array(
				'name' => self::name( $locale, $shared[ self::language_of( $locale ) ] > 1 ),
				// What a screen reader is told the name is written in.
				'lang' => str_replace( '_', '-', (string) preg_replace( '/_(formal|informal)$/', '', $locale ) ),
				'flag' => self::flag( $locale ),
			);
		}

		return $choices;
	}

	/**
	 * The switcher a person chooses their language on, printed at most once per request.
	 *
	 * Prints for everybody, an Administrator too: the menu at the top is the same for all. Nothing is
	 * printed when there is no translation to choose, or after the switcher has already printed earlier
	 * on the same request.
	 *
	 * @param WP_User|int|null $user     The reader, or null for the current visitor, or 0 for signed out.
	 * @param string           $modifier Optional extra class on the `<details>` element (e.g. `wpcpm-language--menu`).
	 */
	public static function picker( $user = null, $modifier = '' ) {
		if ( self::$printed || ! self::catalogs() ) {
			return;
		}

		$signed_in = false;
		$resolved  = null;

		if ( 0 !== $user && '0' !== $user ) {
			$resolved  = WPCPM_Roles::resolve_user( $user );
			$signed_in = $resolved instanceof WP_User && $resolved->exists();
		}

		$chosen  = $signed_in ? self::chosen( $resolved->ID ) : self::cookie_locale();
		$site    = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
		$choices = self::choices( $site, self::catalogs() );
		$current = isset( $choices[ $chosen ] ) ? $choices[ $chosen ] : $choices[''];

		self::$printed = true;
		self::enqueue_style();

		$classes = 'wpcpm-language' . ( '' !== (string) $modifier ? ' ' . trim( (string) $modifier ) : '' );

		echo '<details class="' . esc_attr( $classes ) . '" id="' . esc_attr( self::ANCHOR ) . '">';

		// What is being read, small: the flag, then the name in its own language. "Language" is said
		// to a screen reader, which is told nothing by a flag, and so is the country of a name that
		// has one, "English (United States)": the flag shows it, and the bar has no room for both.
		$region = 1 === preg_match( '/^(.+?)\s+(\([^()]+\))$/u', (string) $current['name'], $name ) && '' !== (string) $current['flag'];

		printf(
			'<summary class="wpcpm-language__current"><span class="screen-reader-text">%1$s</span>%2$s<span class="wpcpm-language__name" lang="%3$s">%4$s%5$s</span></summary>',
			esc_html__( 'Language:', 'wpcredits-program-manager' ),
			wp_kses( self::flag_markup( $current['flag'] ), self::FLAG_TAGS ),
			esc_attr( $current['lang'] ),
			esc_html( $region ? $name[1] : $current['name'] ),
			$region ? '<span class="screen-reader-text"> ' . esc_html( $name[2] ) . '</span>' : ''
		);

		echo '<form class="wpcpm-language__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';

		if ( $signed_in ) {
			wp_nonce_field( self::ACTION, '_wpnonce', true, true );
		}

		echo '<ul class="wpcpm-language__list">';

		foreach ( $choices as $value => $choice ) {
			printf(
				'<li><button type="submit" class="wpcpm-language__choice" name="%1$s" value="%2$s" lang="%3$s"%4$s>%5$s<span class="wpcpm-language__name">%6$s</span></button></li>',
				esc_attr( self::FIELD ),
				esc_attr( $value ),
				esc_attr( $choice['lang'] ),
				(string) $value === $chosen ? ' aria-current="true"' : '',
				wp_kses( self::flag_markup( $choice['flag'] ), self::FLAG_TAGS ),
				esc_html( $choice['name'] )
			);
		}

		echo '</ul>';
		printf(
			'<a class="wpcpm-language__translate" href="%1$s">%2$s</a>',
			esc_url( self::TRANSLATE_URL ),
			esc_html__( 'Help translate this site', 'wpcredits-program-manager' )
		);
		echo '</form>';
		echo '</details>';
	}

	/**
	 * A flag as the page prints it: hidden from a screen reader, which reads the name beside it.
	 *
	 * @param string $flag What `flag()` answered.
	 * @return string Escaped markup, or '' with no flag.
	 */
	private static function flag_markup( $flag ) {
		return '' === $flag ? '' : '<span class="wpcpm-language__flag" aria-hidden="true">' . esc_html( $flag ) . '</span>';
	}

	/**
	 * Keep the language a person chose.
	 *
	 * Signed in: checks the nonce and saves or deletes the account's `locale` meta.
	 * Signed out: no nonce (the header lives on cached pages); sets or deletes the language cookie
	 * when the posted value is an offered locale or empty, and leaves it alone otherwise.
	 */
	public static function handle() {
		if ( is_user_logged_in() ) {
			check_admin_referer( self::ACTION );

			$user_id = get_current_user_id();
			$asked   = WPCPM_Request::posted_exact( self::FIELD, null );

			// Only what the list offered is kept; anything else leaves the account as it was.
			if ( '' === $asked ) {
				delete_user_meta( $user_id, self::META );
			} elseif ( null !== $asked && in_array( $asked, self::catalogs(), true ) ) {
				update_user_meta( $user_id, self::META, $asked );
			}
		} else {
			$asked = WPCPM_Request::posted_exact( self::FIELD, null );
			$year  = defined( 'YEAR_IN_SECONDS' ) ? YEAR_IN_SECONDS : 365 * 86400;

			if ( '' === $asked ) {
				self::write_cookie( '', time() - $year );
			} elseif ( null !== $asked && in_array( $asked, self::catalogs(), true ) ) {
				self::write_cookie( $asked, time() + $year );
			}
		}

		nocache_headers();

		// Back to the page, at its top, where the switcher is: the page in the language chosen is
		// what says it was kept.
		wp_safe_redirect( (string) strtok( WPCPM_Request::back( home_url( '/' ) ), '#' ) );
		exit;
	}

	/**
	 * Write or expire the visitor's language cookie with PHP 7.4's options array.
	 *
	 * @param string $value   An offered locale, or '' when expiring the cookie.
	 * @param int    $expires Unix timestamp for cookie expiry.
	 */
	private static function write_cookie( $value, $expires ) {
		$options = array(
			'expires'  => (int) $expires,
			'path'     => defined( 'COOKIEPATH' ) && '' !== COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) && is_string( COOKIE_DOMAIN ) ? COOKIE_DOMAIN : '',
			'secure'   => function_exists( 'is_ssl' ) && is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);

		if ( null !== self::$cookie_writer ) {
			call_user_func( self::$cookie_writer, self::COOKIE, (string) $value, $options );
			return;
		}

		setcookie( self::COOKIE, (string) $value, $options );
	}
}
