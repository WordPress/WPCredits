<?php
/**
 * The line that shows a reader the site is at work on an answer: a small owl reading a book, and a word that changes.
 *
 * Need help? and the AI Mentor both draw it, with one script (`assets/js/waiting.js`), one stylesheet and one
 * list of words, so a wait looks the same in both. The words are for the eye alone: a screen reader is told once
 * that an answer is on its way, by the box's own line, not again at every change.
 *
 * @package WPCreditsProgramManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * The waiting line's script, style and words.
 */
class WPCPM_Waiting {

	/** The handle of its script and of its style. */
	const HANDLE = 'wpcpm-waiting';

	/**
	 * Register the script and the style, for a box to name among what it depends on.
	 *
	 * @return string[] What to depend on: the handle, alone.
	 */
	public static function register(): array {
		// Registering what is registered already changes nothing, so either box may come first.
		wp_register_style( self::HANDLE, WPCPM_PLUGIN_URL . 'assets/css/waiting.css', array(), WPCPM_VERSION );
		wp_register_script( self::HANDLE, WPCPM_PLUGIN_URL . 'assets/js/waiting.js', array(), WPCPM_VERSION, true );

		return array( self::HANDLE );
	}

	/**
	 * The words, one shown at a time and "..." after each, and the line that takes their place when an answer
	 * takes longer than most.
	 *
	 * @return array{words: string[], longer: string}
	 */
	public static function strings(): array {
		return array(
			'words'  => array(
				__( 'Thinking', 'wpcredits-program-manager' ),
				__( 'Looking in the guides', 'wpcredits-program-manager' ),
				__( 'Tinkering', 'wpcredits-program-manager' ),
				__( 'Sharpening the pencil', 'wpcredits-program-manager' ),
				__( 'Working on it', 'wpcredits-program-manager' ),
				__( 'Connecting the dots', 'wpcredits-program-manager' ),
				// translators: shown beside a small owl that turns its head upside down while it reads.
				__( 'Turning it upside down', 'wpcredits-program-manager' ),
				__( 'Writing', 'wpcredits-program-manager' ),
			),
			'longer' => __( 'This one takes a little longer', 'wpcredits-program-manager' ),
		);
	}
}
