<?php
/**
 * The header's Get involved menu (theme 1.32.12, the product owner's design of 5 November 2026).
 *
 * One outlined button, "Get involved", closes the site's menu, the same for everyone since theme 1.32.41 (the
 * product owner, 29 December 2026), so the bar reads: the site's name, the site's links, Partners (while the
 * Partners page is public), Get involved, the language, and Log in or the reader's picture. The button opens a
 * small panel of rows, one for each role, mentors first, and Slack last, each an icon, a verb-first title and one
 * line (`wpcredits_involve_rows()`).
 *
 * It is drawn in two places, from the same rows:
 *
 * - the bar: the Get involved block (blocks/get-involved), hooked as the navigation's last item after the
 *   Partners link (`wpcredits_involve_hook()`), prints a disclosure, a `<button>` with `aria-expanded` and
 *   `aria-controls` and the panel it names (`wpcredits_involve_menu_html()`). The block's view script opens
 *   and closes it; the stylesheet places the panel against the item, so opening it moves nothing, and without
 *   JavaScript opens it under the pointer and while the focus is in it, so its links are always reached;
 * - a phone's open menu: the same rows under a "Get involved" heading, after the site's links in the
 *   navigation's content (`wpcredits_involve_navigation()`), and shown only there, where the bar's item is
 *   hidden. A navigation that holds the menu is never a lone item (inc/header.php), so on a phone it is always
 *   the menu button and this panel.
 *
 * The Site Editor, used signed in and reading the menu over the REST API, is never offered the block, so a
 * menu saved there never holds it or lists it as ignored.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The block the bar's menu is, hooked at the navigation's end. */
const WPCREDITS_INVOLVE_BLOCK = 'wpcredits/get-involved';

/**
 * The student registration form's address while the plugin takes registrations, '' otherwise: the plugin's
 * switch is on and its page published (`WPCPM_Student_Registration_Form::is_open()` and `page_url()`).
 * Every call is guarded, so the theme works without the plugin, and with one older than the form.
 *
 * @return string
 */
function wpcredits_student_registration_url() {
	$form = 'WPCPM_Student_Registration_Form';

	if ( ! class_exists( $form ) || ! method_exists( $form, 'is_open' ) || ! method_exists( $form, 'page_url' ) || ! call_user_func( array( $form, 'is_open' ) ) ) {
		return '';
	}

	return (string) call_user_func( array( $form, 'page_url' ) );
}

/**
 * Where the steps for joining Slack are: the FAQ page's answer to it while the page is published, found as the
 * header's own link to the page is (`wpcredits_site_menu_page()`), and the WordPress community's own page about its
 * Slack until then. Never a channel: a channel's address opens a sign-in page, which says nothing to somebody without
 * an account.
 *
 * @return string
 */
function wpcredits_join_slack_url() {
	$faq = wpcredits_site_menu_page( WPCREDITS_FAQ_SLUG );

	return null !== $faq ? get_permalink( $faq->ID ) . '#join-slack' : 'https://make.wordpress.org/chat/';
}

/**
 * The menu's rows, mentors first, the same for everyone, whatever they already are (the product owner, 29
 * December 2026):
 *
 * - "Mentor students", to the mentor application;
 * - "Partner as an institution", to the institution application, and "Become a sponsor", to the sponsor
 *   application; the sponsor row only while the Partners page is published, the test the Partners link is
 *   hooked by (`wpcredits_partners_live()`; the product owner, 5 November 2026);
 * - "Register as a student", to the student registration form, only while the plugin's form is open
 *   (`wpcredits_student_registration_url()`);
 * - "Join us on Slack", always and always last, to the steps for joining (`wpcredits_join_slack_url()`): the other
 *   rows are ways into the program, and this one is for whoever has a question first.
 *
 * An address the plugin cannot give falls back as every link to one of the site's own pages does
 * (`wpcredits_hub_url()`).
 *
 * @return array[] Each row: `key` (`mentor`, `institution`, `sponsor`, `student`, `slack`), `icon` (inc/icons.php),
 *                 `title`, `line` and `url`.
 */
function wpcredits_involve_rows() {
	$rows = array(
		array(
			'key'   => 'mentor',
			'icon'  => 'people',
			'title' => __( 'Mentor students', 'wpcredits-theme' ),
			'line'  => __( 'Guide a student\'s first contribution', 'wpcredits-theme' ),
			'url'   => wpcredits_mentor_application_url(),
		),
		array(
			'key'   => 'institution',
			'icon'  => 'institution',
			'title' => __( 'Partner as an institution', 'wpcredits-theme' ),
			'line'  => __( 'A free program for your students', 'wpcredits-theme' ),
			'url'   => wpcredits_hub_url( 'institution_application' ),
		),
	);

	if ( wpcredits_partners_live() ) {
		$rows[] = array(
			'key'   => 'sponsor',
			'icon'  => 'star',
			'title' => __( 'Become a sponsor', 'wpcredits-theme' ),
			'line'  => __( 'Fund mentors and student work', 'wpcredits-theme' ),
			'url'   => wpcredits_hub_url( 'sponsor_application' ),
		);
	}

	$register = wpcredits_student_registration_url();

	if ( '' !== $register ) {
		$rows[] = array(
			'key'   => 'student',
			'icon'  => 'student',
			'title' => __( 'Register as a student', 'wpcredits-theme' ),
			'line'  => __( 'Join the WordPress Credits Program', 'wpcredits-theme' ),
			'url'   => $register,
		);
	}

	$rows[] = array(
		'key'   => 'slack',
		'icon'  => 'comment',
		'title' => __( 'Join us on Slack', 'wpcredits-theme' ),
		'line'  => __( 'How to join and ask questions', 'wpcredits-theme' ),
		'url'   => wpcredits_join_slack_url(),
	);

	return $rows;
}

/**
 * The rows as a list: each a link holding the role's icon, hidden from screen readers, then its title and
 * its line. On the page a row leads to it is marked as the page being viewed, as the 1.32.7 buttons were on
 * their form's page.
 *
 * @param array[] $rows       As `wpcredits_involve_rows()` gives them.
 * @param string  $labelledby The ID of the heading that names the list, or '' for none.
 * @return string
 */
function wpcredits_involve_rows_html( array $rows, $labelledby = '' ) {
	$viewed = is_singular( 'page' ) ? untrailingslashit( (string) get_permalink( get_queried_object_id() ) ) : '';
	$items  = '';

	foreach ( $rows as $row ) {
		$items .= sprintf(
			'<li class="wpc-involve__row"><a class="wpc-involve__link" href="%1$s"%2$s>%3$s<span class="wpc-involve__text"><span class="wpc-involve__title">%4$s</span> <span class="wpc-involve__line">%5$s</span></span></a></li>',
			esc_url( $row['url'] ),
			'' !== $viewed && untrailingslashit( $row['url'] ) === $viewed ? ' aria-current="page"' : '',
			wpcredits_get_icon( $row['icon'], 20, 'wpc-involve__icon' ),
			esc_html( $row['title'] ),
			esc_html( $row['line'] )
		);
	}

	return sprintf(
		'<ul class="wpc-involve__rows"%1$s>%2$s</ul>',
		'' !== $labelledby ? ' aria-labelledby="' . esc_attr( $labelledby ) . '"' : '',
		$items
	);
}

/**
 * The bar's menu: one navigation item holding the button and the panel it opens, the button's next element.
 * The button is printed plain, with no `aria-expanded` and no `aria-controls`: without JavaScript the panel
 * opens under the pointer and while the focus is in the item (style.css), so a button that said collapsed
 * would be wrong. The block's script gives it both, collapsed and naming the panel, when it takes over. Its
 * chevron is hidden from screen readers. With no row to offer there is no menu at all.
 *
 * @return string '' when the reader is offered no row.
 */
function wpcredits_involve_menu_html() {
	$rows = wpcredits_involve_rows();

	if ( ! $rows ) {
		return '';
	}

	$panel = wp_unique_id( 'wpc-involve-' );

	return sprintf(
		'<li class="wp-block-navigation-item wpc-involve"><button type="button" class="wpc-involve__toggle">%2$s%3$s</button><div class="wpc-involve__panel" id="%1$s">%4$s</div></li>',
		esc_attr( $panel ),
		/* translators: The header's button that opens the list of ways to take part in the program. */
		esc_html__( 'Get involved', 'wpcredits-theme' ),
		wpcredits_get_icon( 'chevron-down', 16, 'wpc-involve__chevron' ),
		wpcredits_involve_rows_html( $rows )
	);
}

/**
 * The panel's list: the same rows under a "Get involved" heading that names them, an `h2` a screen reader
 * finds among the page's headings, for the top of a phone's open menu. No button and nothing to open: it is rows of the panel it
 * sits in.
 *
 * @return string '' when the reader is offered no row.
 */
function wpcredits_involve_list_html() {
	$rows = wpcredits_involve_rows();

	if ( ! $rows ) {
		return '';
	}

	$title = wp_unique_id( 'wpc-involve-title-' );

	return sprintf(
		'<div class="wpc-involve-list"><h2 class="wpc-involve-list__title" id="%1$s">%2$s</h2>%3$s</div>',
		esc_attr( $title ),
		/* translators: The heading over the ways to take part in the program, at the top of the menu on a phone. */
		esc_html__( 'Get involved', 'wpcredits-theme' ),
		wpcredits_involve_rows_html( $rows, $title )
	);
}

/**
 * Hook the Get involved block as a navigation's last item, after the Partners link (inc/partners.php hooks
 * that at priority 10, this runs at 20), on the site's own pages. The Site Editor, which is used signed in and
 * reads a menu over the REST API, is hooked nothing (`wpcredits_partners_front_end()`).
 *
 * @param string[] $hooked   The block types hooked at this position.
 * @param string   $position Where: before, after, first_child or last_child.
 * @param string   $anchor   The anchor block's type.
 * @return string[]
 */
function wpcredits_involve_hook( $hooked, $position, $anchor ) {
	if ( 'last_child' === $position && 'core/navigation' === $anchor && ( ! is_user_logged_in() || wpcredits_partners_front_end() ) && wpcredits_involve_rows() ) {
		$hooked[] = WPCREDITS_INVOLVE_BLOCK;
	}

	return $hooked;
}
add_filter( 'hooked_block_types', 'wpcredits_involve_hook', 20, 3 );

/**
 * Put the panel's list first in a navigation that holds the bar's menu: in its content, before its list of
 * items, so a phone's open menu starts with the rows under their heading, in reading order. The stylesheet
 * shows the list there alone and hides the bar's item in the open menu. A navigation without the menu is
 * left as it is. After the lone count (priority 11 to its 10), which never marks such a navigation lone.
 *
 * @param string $content Rendered block HTML.
 * @return string
 */
function wpcredits_involve_navigation( $content ) {
	if ( false === strpos( (string) $content, 'wpc-involve__toggle' ) ) {
		return $content;
	}

	if ( ! preg_match( '#<ul\b[^>]*\sclass="[^"]*(?<![\w-])wp-block-navigation__container(?![\w-])[^"]*"[^>]*>#', $content, $list, PREG_OFFSET_CAPTURE ) ) {
		return $content;
	}

	$rows = wpcredits_involve_list_html();

	if ( '' === $rows ) {
		return $content;
	}

	// Since theme 1.32.20 the menu holds the site's own links (inc/site-menu.php), and the open menu
	// reads as the bar does: those links first, then Get involved. The list of items is the last list
	// the navigation holds, a submenu's being inside it, so its end is the last `</ul>`. A navigation
	// whose list does not close is left with the rows first, as they were.
	$end = strrpos( $content, '</ul>' );

	return ( false === $end || $end < $list[0][1] )
		? substr_replace( $content, $rows, $list[0][1], 0 )
		: substr_replace( $content, $rows, $end + 5, 0 );
}
add_filter( 'render_block_core/navigation', 'wpcredits_involve_navigation', 11 );
