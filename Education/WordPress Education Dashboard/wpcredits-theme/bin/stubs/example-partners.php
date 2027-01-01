<?php
/**
 * Invented partnership levels for the checks, and the markup that holds them: the levels, their amounts
 * and the Partners page's wording are the site's content and are in no file of the theme
 * (bin/test-partner-content.php), so every check reads levels made up here. Load it after hub-wp.php and
 * inc/partners.php.
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line stand-in, not theme code.

/**
 * Two example levels, the lower first, as plain text: each its name, amount, short amount, lead and five
 * items, the upper one with a tag.
 *
 * @return array[]
 */
function wpcredits_test_example_levels() {
	return array(
		array(
			'name'   => 'Example level one',
			'amount' => '123 a year',
			'short'  => '123',
			'lead'   => 'The first example level.',
			'items'  => array( 'Example item A', 'Example item B', 'Example item C', 'Example item D', 'Example item E' ),
		),
		array(
			'name'   => 'Example level two',
			'amount' => 'From 456 a year',
			'short'  => 'From 456',
			'tag'    => 'Example tag',
			'lead'   => 'Everything in Example level one, plus:',
			'items'  => array( 'Example item F', 'Example item G', 'Example item H', 'Example item I', 'Example item J' ),
		),
	);
}

/**
 * The five example levels of bin/fixtures/saved-partners.html, as plain text, the lowest first: what its
 * cards, as theme 1.31 drew them, and its table's head say.
 *
 * @return array[]
 */
function wpcredits_test_example_saved_levels() {
	$numbers = array( 'one', 'two', 'three', 'four', 'five' );
	$amounts = array(
		array( 'Nothing to pay', 'Nothing' ),
		array( '123 a year', '123' ),
		array( '456 a year', '456' ),
		array( '789 a year', '789' ),
		array( 'From 1011 a year', 'From 1011' ),
	);
	$levels  = array();

	foreach ( $numbers as $at => $number ) {
		$level = array(
			'name'   => 'Example level ' . $number,
			'amount' => $amounts[ $at ][0],
			'short'  => $amounts[ $at ][1],
		);

		if ( 4 === $at ) {
			$level['tag'] = 'Example tag';
		}

		$level['lead']  = 0 === $at ? 'The first example level.' : 'Everything in Example level ' . $numbers[ $at - 1 ] . ', plus:';
		$level['items'] = array_map( static function ( $item ) use ( $number ) { return 'Example item ' . $item . ' of level ' . $number; }, array( 'one', 'two', 'three' ) );
		$levels[]       = $level;
	}

	return $levels;
}

/**
 * The sections of a Partners page that hold its levels, as the Site Editor saves them: the #levels group,
 * a head and the Partner levels block in it, then the #glance group, its heading, which names the table,
 * and the Levels at a glance block in it.
 *
 * @param string|null $levels The Partner levels block's markup, or null for the two example levels'.
 * @return string Block markup.
 */
function wpcredits_test_example_sections( $levels = null ) {
	$levels = null === $levels ? wpcredits_partner_levels_markup( wpcredits_test_example_levels() ) : $levels;

	return '<!-- wp:group {"align":"wide","anchor":"levels","className":"wpc-partners-levels wpc-hub-anchored","style":{"spacing":{"padding":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div id="levels" class="wp-block-group alignwide wpc-partners-levels wpc-hub-anchored" style="padding-top:48px;padding-bottom:48px"><!-- wp:group {"className":"wpc-hub-head","layout":{"type":"default"}} -->
<div class="wp-block-group wpc-hub-head"><!-- wp:heading -->
<h2 class="wp-block-heading">Example levels</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

' . $levels . '</div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","anchor":"glance","className":"wpc-partners-glance wpc-hub-anchored","style":{"spacing":{"padding":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div id="glance" class="wp-block-group alignwide wpc-partners-glance wpc-hub-anchored" style="padding-top:48px;padding-bottom:48px"><!-- wp:group {"className":"wpc-hub-head","layout":{"type":"default"}} -->
<div class="wp-block-group wpc-hub-head"><!-- wp:heading -->
<h2 class="wp-block-heading" id="wpc-partners-glance-title">Example table</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

' . wpcredits_partner_glance_markup() . '</div>
<!-- /wp:group -->';
}

/**
 * A saved copy of the Partners template with levels in it: the theme's own file, its patterns in place,
 * with the sections that hold the levels before the page's listing.
 *
 * @param string|null $sections Those sections' block markup, or null for the two example levels'.
 * @return string Block markup.
 */
function wpcredits_test_example_template( $sections = null ) {
	$template = preg_replace_callback(
		'#<!-- wp:pattern \{"slug":"wpcredits/([a-z-]+)"\} /-->#',
		static function ( $part ) { return trim( wpcredits_test_pattern( $part[1] . '.php' ) ); },
		(string) file_get_contents( WPCREDITS_THEME_DIR . 'templates/page-partners.html' )
	);
	$listing  = '<!-- wp:group {"align":"wide","anchor":"partners"';

	return str_replace( $listing, ( null === $sections ? wpcredits_test_example_sections() : $sections ) . "\n\n" . $listing, (string) $template );
}
