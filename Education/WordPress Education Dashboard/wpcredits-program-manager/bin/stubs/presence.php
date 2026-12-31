<?php
/**
 * `WPCPM_Presence` for a suite that draws a record's page: it writes down which record's line was asked for, and draws
 * what the suite hands it, by default nothing, as on a site without Presence API.
 *
 * What the line says, and to whom, is `bin/test-presence.php`'s. A suite that draws a record's page and asks nothing
 * about the line loads the class itself, which answers nothing while its must-use file is not there.
 */

final class WPCPM_Presence {
	/** @var string[] The lines asked for since the suite last emptied it, as `kind:key`. */
	public static $asked = array();

	/** @var string What each of them draws. */
	public static $box = '';

	/** @var string What Scheduled tasks and health says about the check on who is online. */
	public static $health = '';

	public static function health_line(): string {
		return self::$health;
	}

	public static function line( string $kind, string $key ): string {
		self::$asked[] = $kind . ':' . $key;

		return self::$box;
	}
}

/**
 * What a drawing asked for, and where its line stands.
 *
 * @param callable $draw   Draws the page and answers its markup.
 * @param string   $after  What the line comes after: at once when `$before` is ''.
 * @param string   $before What it comes before.
 * @return array The lines asked for; how often the box is on the page; whether it stands there.
 */
function wpcpm_test_presence( callable $draw, string $after = '</header>', string $before = '' ): array {
	WPCPM_Presence::$asked = array();
	WPCPM_Presence::$box   = '<!--who is here-->';
	$html                  = (string) $draw();
	WPCPM_Presence::$box   = '';
	$at                    = strpos( $html, '<!--who is here-->' );

	return array(
		WPCPM_Presence::$asked,
		substr_count( $html, '<!--who is here-->' ),
		'' === $before
			? false !== strpos( $html, $after . '<!--who is here-->' )
			: false !== $at && strpos( $html, $after ) < $at && strpos( $html, $before ) > $at,
	);
}
