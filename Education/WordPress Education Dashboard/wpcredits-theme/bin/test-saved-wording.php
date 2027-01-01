<?php
/**
 * The theme's files against two of the templates saved on the site: the homepage (`front-page`) and the
 * Education Hub (`page-education-hub`). The third, the Partners page, is content of the site alone: the
 * theme's file holds none of its words (bin/test-partner-content.php).
 *
 * Once a template is saved in the Site Editor WordPress draws the saved copy, and the theme's file waits
 * behind it: a reset in the Site Editor puts the file back. So the files hold the words and links the site
 * shows (the owner, 1 January 2027). The saved copies are bin/fixtures/saved-front-page-1-32-48.html and
 * saved-education-hub-1-32-48.html, as the site held them on that day under theme 1.32.48.
 *
 * Each template of the theme is expanded with its patterns, as the Site Editor would save it, and read
 * beside its saved copy three times:
 *
 * - its words and links: every text, link, picture and anchor, and every attribute of a block the theme
 *   or the plugin draws, in the order of the markup;
 * - its blocks: each block with its attributes and the tags it saves, with their classes and styles, so a
 *   reset page looks as the saved one does;
 * - what a visitor reads, every block of the theme rendered.
 *
 * A difference kept on purpose is listed in `$kept`, with the reason. Any other fails, and so does one
 * listed that is no longer there.
 *
 * Run from the theme root:  php bin/test-saved-wording.php
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/hub-wp.php';

function get_post_field( $field, $post = 0 ) { return ''; }
function get_stylesheet() { return 'wpcredits-theme'; }

require_once WPCREDITS_THEME_DIR . 'inc/icons.php';
require_once WPCREDITS_THEME_DIR . 'inc/template-tags.php';
require_once WPCREDITS_THEME_DIR . 'inc/hub.php';
require_once WPCREDITS_THEME_DIR . 'inc/hub-content.php';
require_once WPCREDITS_THEME_DIR . 'inc/get-involved.php';

/* The plugin's pages, at the addresses they have on the site, its own address the stub's. */
class WPCPM_Mentors_Dashboard {
	public static function page_url() { return 'https://site.example/mentor-dashboard/'; }
}
class WPCPM_Mentor_Application_Form {
	public static function page_url() { return 'https://site.example/become-a-mentor/'; }
}
class WPCPM_Institution_Application {
	public static function page_url() { return 'https://site.example/institution-application/'; }
}
class WPCPM_Sponsor_Application {
	public static function page_url() { return 'https://site.example/sponsor-application/'; }
}

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;

	++$total;

	$ok = $actual === $expected;

	if ( ! $ok ) {
		++$fail;
	}

	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";

	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * A text as it is compared: its entities read and its white space run together.
 *
 * @param string $text A text.
 * @return string
 */
function plain( $text ) {
	return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/**
 * A theme template with each pattern's content in place, as the Site Editor saves a copy of it.
 *
 * @param string $slug The template's slug.
 * @return string Block markup.
 */
function expanded( $slug ) {
	return (string) preg_replace_callback(
		'#<!-- wp:pattern \{"slug":"wpcredits/([a-z-]+)"\} /-->#',
		static function ( $part ) { return trim( wpcredits_test_pattern( $part[1] . '.php' ) ); },
		(string) file_get_contents( WPCREDITS_THEME_DIR . 'templates/' . $slug . '.html' )
	);
}

/**
 * A saved copy, the site's own address written as the stub's, so a link to a page of the site is compared
 * with what the theme's file prints for that page.
 *
 * @param string $name The fixture's name, without `saved-` and the version.
 * @return string Block markup.
 */
function saved( $name ) {
	return str_replace(
		'https://wordpresseducation.org/',
		'https://site.example/',
		(string) file_get_contents( __DIR__ . '/fixtures/saved-' . $name . '-1-32-48.html' )
	);
}

/**
 * The elements of some HTML, in order, those inside an svg left out.
 *
 * @param string $html The HTML.
 * @return DOMElement[]
 */
function elements( $html ) {
	if ( '' === trim( $html ) ) {
		return array();
	}

	$document = new DOMDocument();

	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();

	return iterator_to_array( ( new DOMXPath( $document ) )->query( '//body//*[not(ancestor::*[local-name()="svg"])]' ), false );
}

/**
 * The words and links in some HTML: for each element that holds text of its own, and is in none that does,
 * its tag and its whole text; each link's words and address; each picture's address and its words for a
 * screen reader; and each id, which a link can lead to.
 *
 * @param string $html The HTML.
 * @return string[]
 */
function words_of_html( $html ) {
	$said    = array();
	$holders = array();

	foreach ( elements( $html ) as $element ) {
		if ( $element->hasAttribute( 'id' ) ) {
			$said[] = 'id #' . $element->getAttribute( 'id' );
		}

		$inside = false;

		for ( $above = $element->parentNode; $above; $above = $above->parentNode ) {
			$inside = $inside || in_array( $above, $holders, true );
		}

		foreach ( $inside ? array() : iterator_to_array( $element->childNodes ) as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType && '' !== plain( $child->textContent ) ) {
				$holders[] = $element;
				$said[]    = $element->nodeName . ': ' . plain( $element->textContent );
				break;
			}
		}

		if ( 'a' === $element->nodeName ) {
			$said[] = 'link: ' . plain( $element->textContent ) . ' => ' . $element->getAttribute( 'href' );
		}

		if ( 'img' === $element->nodeName ) {
			$said[] = 'picture: ' . $element->getAttribute( 'src' ) . ' | ' . $element->getAttribute( 'alt' );
		}
	}

	return $said;
}

/**
 * Whether the server draws a block from its attributes: the theme's and the plugin's own, a template part
 * and the page's content. Any other is a static block, its text in the markup it saves.
 *
 * @param string $name The block's name.
 * @return bool
 */
function drawn( $name ) {
	return 0 !== strpos( $name, 'core/' ) || in_array( $name, array( 'core/template-part', 'core/post-content' ), true );
}

/**
 * The attributes of a block, one to a line, whatever order they were written in: `links.0.label: Courses`.
 *
 * @param array  $attributes The attributes.
 * @param string $path       Where they are.
 * @return string[]
 */
function attribute_lines( array $attributes, $path = '' ) {
	$lines = array();

	if ( array_values( $attributes ) !== $attributes ) {
		ksort( $attributes );
	}

	foreach ( $attributes as $key => $value ) {
		$lines = array_merge( $lines, is_array( $value ) ? attribute_lines( $value, $path . $key . '.' ) : array( $path . $key . ': ' . plain( is_bool( $value ) ? json_encode( $value ) : $value ) ) );
	}

	return $lines;
}

/**
 * The words and links of some block markup, in its order.
 *
 * @param array[] $blocks Parsed blocks.
 * @return string[]
 */
function words( array $blocks ) {
	$said = array();

	foreach ( $blocks as $block ) {
		if ( null !== $block['blockName'] && drawn( $block['blockName'] ) ) {
			$said[] = 'block ' . $block['blockName'];

			// WordPress writes the theme's name into each template part it reads from a theme's file.
			foreach ( attribute_lines( 'core/template-part' === $block['blockName'] ? array_diff_key( $block['attrs'], array( 'theme' => 0 ) ) : $block['attrs'] ) as $line ) {
				$said[] = $block['blockName'] . ' ' . $line;
			}
		}

		$said = array_merge( $said, words_of_html( $block['innerHTML'] ), words( $block['innerBlocks'] ) );
	}

	return $said;
}

/**
 * The blocks of some markup, in its order, each as deep as it sits: a static block's name and attributes
 * (its metadata, which is the editor's own, left out), and the tags it saves with their attributes, the
 * classes and the styles in one order, the words' own (an address, an id) left to words().
 *
 * @param array[] $blocks Parsed blocks.
 * @param string  $in     The indent.
 * @return string[]
 */
function shape( array $blocks, $in = '' ) {
	$said = array();

	foreach ( $blocks as $block ) {
		if ( null === $block['blockName'] ) {
			continue;
		}

		$attributes = drawn( $block['blockName'] ) ? array() : array_diff_key( $block['attrs'], array( 'metadata' => 0, 'anchor' => 0 ) );

		// Level 2 is a heading's default, which the Site Editor does not write.
		if ( 'core/heading' === $block['blockName'] && 2 === ( $attributes['level'] ?? 0 ) ) {
			unset( $attributes['level'] );
		}

		$said[] = $in . $block['blockName'] . ( $attributes ? ' { ' . implode( '; ', attribute_lines( $attributes ) ) . ' }' : '' );

		foreach ( elements( $block['innerHTML'] ) as $element ) {
			$tag = $element->nodeName;

			foreach ( array( 'class', 'style', 'target', 'rel', 'width', 'height', 'aria-hidden' ) as $name ) {
				if ( $element->hasAttribute( $name ) ) {
					$values = preg_split( 'style' === $name ? '/\s*;\s*/' : '/\s+/', trim( $element->getAttribute( $name ) ), -1, PREG_SPLIT_NO_EMPTY );

					sort( $values );

					$tag .= ' ' . $name . '="' . implode( ' ', $values ) . '"';
				}
			}

			$said[] = $in . '  <' . $tag . '>';
		}

		$said = array_merge( $said, shape( $block['innerBlocks'], $in . '    ' ) );
	}

	return $said;
}

/**
 * Where two lists differ: each run of lines only the saved copy has, with the run only the file has in its
 * place.
 *
 * @param string[] $saved The saved copy's lines.
 * @param string[] $file  The file's.
 * @return array[] Each `saved` and `file`, a list of lines.
 */
function differences( array $saved, array $file ) {
	$rows  = count( $saved );
	$cols  = count( $file );
	$same  = array_fill( 0, $rows + 1, array_fill( 0, $cols + 1, 0 ) );
	$found = array();
	$open  = array( 'saved' => array(), 'file' => array() );

	for ( $i = $rows - 1; $i >= 0; $i-- ) {
		for ( $j = $cols - 1; $j >= 0; $j-- ) {
			$same[ $i ][ $j ] = $saved[ $i ] === $file[ $j ] ? $same[ $i + 1 ][ $j + 1 ] + 1 : max( $same[ $i + 1 ][ $j ], $same[ $i ][ $j + 1 ] );
		}
	}

	for ( $i = 0, $j = 0; $i < $rows || $j < $cols; ) {
		if ( $i < $rows && $j < $cols && $saved[ $i ] === $file[ $j ] ) {
			if ( $open['saved'] || $open['file'] ) {
				$found[] = $open;
				$open    = array( 'saved' => array(), 'file' => array() );
			}

			++$i;
			++$j;
		} elseif ( $j >= $cols || ( $i < $rows && $same[ $i + 1 ][ $j ] >= $same[ $i ][ $j + 1 ] ) ) {
			$open['saved'][] = $saved[ $i++ ];
		} else {
			$open['file'][] = $file[ $j++ ];
		}
	}

	if ( $open['saved'] || $open['file'] ) {
		$found[] = $open;
	}

	return $found;
}

/**
 * Check that a file differs from its saved copy in what is kept on purpose, and in nothing else.
 *
 * @param string   $label What is compared.
 * @param string[] $saved The saved copy's lines.
 * @param string[] $file  The file's.
 * @param array[]  $kept  The differences kept, by their reason, each `saved` and `file`, or a list of them.
 */
function ck_same( $label, array $saved, array $file, array $kept ) {
	$found    = differences( $saved, $file );
	$expected = array();

	foreach ( $kept as $why => $difference ) {
		foreach ( isset( $difference['saved'] ) ? array( $difference ) : $difference as $one ) {
			$expected[] = $one;
		}

		echo '       kept: ' . $why . "\n";
	}

	$order = static function ( array $list ) {
		$list = array_map( static function ( $one ) { return json_encode( $one, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }, $list );

		sort( $list );

		return $list;
	};

	ck( $label . ( $kept ? ', but for what is kept' : '' ),
		array(
			'not meant'        => array_values( array_diff( $order( $found ), $order( $expected ) ) ),
			'listed, not there' => array_values( array_diff( $order( $expected ), $order( $found ) ) ),
			'how many'         => count( $found ),
			'anything read'    => count( $saved ) > 20,
		),
		array(
			'not meant'        => array(),
			'listed, not there' => array(),
			'how many'         => count( $expected ),
			'anything read'    => true,
		) );
}

/* ---- what is kept on purpose ------------------------------------------------------ */

$mentor_page   = 'https://site.example/mentor-dashboard/';
$mentor_button = array(
	'saved' => array( 'link: Open your Mentor Report Card => ' . $mentor_page ),
	'file'  => array( 'link: Open your Mentor Report Card => https://site.example/wp-login.php?redirect_to=' . rawurlencode( $mentor_page ) ),
);
$sponsor_strip = array( 'block wpcpm/sponsors', 'wpcpm/sponsors align: wide', 'wpcpm/sponsors variant: strip' );
$sponsor       = array( 'a: Sponsor', 'link: Sponsor => https://site.example/sponsor-application/' );

$kept = array(
	'front-page'         => array(
		'words' => array(
			'Open your Mentor Report Card goes through sign-in, so a mentor who is signed out lands on it after signing in' => $mentor_button,
			'the sponsor logo strip, which the saved homepage does not have' => array( 'saved' => array(), 'file' => $sponsor_strip ),
		),
		'shape' => array(
			'the space above the first section: 56px, where the saved page has none' => array(
				'saved' => array( '        core/columns { className: wpc-hero__cols; style.spacing.padding.bottom: 48px; style.spacing.padding.top: 0; verticalAlignment: center }', '          <div class="are-vertically-aligned-center wp-block-columns wpc-hero__cols" style="padding-bottom:48px padding-top:0">' ),
				'file'  => array( '        core/columns { className: wpc-hero__cols; style.spacing.padding.bottom: 48px; style.spacing.padding.top: 56px; verticalAlignment: center }', '          <div class="are-vertically-aligned-center wp-block-columns wpc-hero__cols" style="padding-bottom:48px padding-top:56px">' ),
			),
			'the photo\'s own width and height, which keep its place while it loads' => array( 'saved' => array( '                  <img>' ), 'file' => array( '                  <img width="1240" height="745">' ) ),
			'the sponsor logo strip' => array( 'saved' => array(), 'file' => array( '    wpcpm/sponsors' ) ),
		),
		'read'  => array(
			'Open your Mentor Report Card goes through sign-in' => $mentor_button,
		),
	),
	'page-education-hub' => array(
		'words' => array(
			'the status of the five live program cards, which is the card\'s default, so the page reads it the same' => array_fill( 0, 5, array( 'saved' => array(), 'file' => array( 'wpcredits/program-card status: live' ) ) ),
			'the Sponsor button in the closing band' => array( 'saved' => array(), 'file' => $sponsor ),
		),
		'shape' => array(
			'the Sponsor button in the closing band' => array(
				'saved' => array(),
				'file'  => array( '                        core/button { className: is-style-outline wpc-button--large }', '                          <div class="is-style-outline wp-block-button wpc-button--large">', '                          <a class="wp-block-button__link wp-element-button">' ),
			),
		),
		'read'  => array(
			'the Sponsor button in the closing band' => array( 'saved' => array(), 'file' => $sponsor ),
		),
	),
);

/* ---- the two pages ------------------------------------------------------------------ */

$pages = array(
	'front-page'         => 'front-page',
	'page-education-hub' => 'education-hub',
);

foreach ( $pages as $slug => $name ) {
	echo "\n=== $slug ===\n";

	$saved_markup = saved( $name );
	$file_markup  = expanded( $slug );

	ck_same( $slug . ': the words and links of the theme\'s files are the saved page\'s', words( parse_blocks( $saved_markup ) ), words( parse_blocks( $file_markup ) ), $kept[ $slug ]['words'] );
	ck_same( $slug . ': its blocks, their classes and their spaces are the saved page\'s', shape( parse_blocks( $saved_markup ) ), shape( parse_blocks( $file_markup ) ), $kept[ $slug ]['shape'] );

	$file_html = do_blocks( $file_markup );

	ck_same( $slug . ': a visitor reads the same', words_of_html( do_blocks( $saved_markup ) ), words_of_html( $file_html ), $kept[ $slug ]['read'] );

	$ids = array();

	foreach ( words_of_html( $file_html ) as $line ) {
		if ( 0 === strpos( $line, 'id #' ) ) {
			$ids[] = substr( $line, 3 );
		}
	}

	preg_match_all( '/<a [^>]*href="(#[^"]*)"/', $file_html, $to );

	ck( $slug . ': every link into the page leads to a part of it, and none to nowhere', array_values( array_diff( $to[1], $ids ) ), array() );
}

echo "\n=== What is mended, and who is signed in ===\n";

$band_lede = static function ( $markup ) { return wpcredits_test_block_in( $markup, 'wpcredits/course-band' )['attrs']['lede'] ?? null; };

ck( 'page-education-hub: the courses\' lede ends at its full stop in the file; the saved page has a space after it, which nobody sees', array( $band_lede( expanded( 'page-education-hub' ) ), $band_lede( saved( 'education-hub' ) ) ), array( 'Compare the five courses below.', 'Compare the five courses below. ' ) );

$GLOBALS['logged_in'] = true;
$signed_in            = words( parse_blocks( expanded( 'front-page' ) ) );
$GLOBALS['logged_in'] = false;

ck( 'front-page: for a mentor who is signed in, the button leads where the saved page\'s does, under the same sentence', array( in_array( $mentor_button['saved'][0], $signed_in, true ), in_array( 'p: Your students, their details and your call notes are on one page.', $signed_in, true ) ), array( true, true ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
