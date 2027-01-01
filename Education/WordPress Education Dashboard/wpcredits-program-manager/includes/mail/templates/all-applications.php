<?php
/**
 * The email about applications of every kind, as the template registry ships it (1.123.169).
 *
 * Read by `WPCPM_Mail_Templates::all()`, which adds the email's name, area and audience from the catalog. It is sent by
 * `WPCPM_Applications_Weekly`, once a week, and has an area of its own since it is about institutions, mentors and
 * sponsors together.
 *
 * The applicants' names go in the body alone, never in the subject, which the mail log keeps. The site's signature and
 * footer end it.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A day some whole days ago, on the site's clock, in its date format, for the example.
$wpcpm_ago = static function ( $days ) {
	return ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-' . abs( (int) $days ) . ' days' )->format( (string) get_option( 'date_format' ) );
};

return array(
	'applications-waiting-weekly' => array(
		'trigger'      => __( 'On Monday morning on the site\'s clock, once a week, when an application has waited longer than the days set in Settings, on the card Who is emailed. Each kind, institutions, mentors and sponsors, goes to the people who are told about a new one. An institution\'s application that has its own Administrator goes to that person alone. Nothing goes when none has waited that long.', 'wpcredits-program-manager' ),
		'subject'      => sprintf(
			/* translators: 1: site name, 2: how many, such as "2 applications have waited", 3: a number of days, such as "7 days". */
			__( '[%1$s] %2$s longer than %3$s', 'wpcredits-program-manager' ),
			'{site_name}',
			'{waiting}',
			'{days}'
		),
		'body'         => sprintf(
			/* translators: 1: how many, such as "2 applications have waited", 2: a number of days, such as "7 days". */
			__( '%1$s longer than %2$s:', 'wpcredits-program-manager' ),
			'{waiting}',
			'{days}'
		) . "\n{applications}",
		'eol'          => "\r\n",
		'placeholders' => array(
			'site_name'    => array(
				'means'     => __( 'The site\'s name.', 'wpcredits-program-manager' ),
				'example'   => static function () {
					return WPCPM_Mail::site_name();
				},
				'required'  => false,
				'body_only' => false,
			),
			'waiting'      => array(
				'means'     => __( 'How many of the applications this person is told about have waited, in words.', 'wpcredits-program-manager' ),
				'example'   => '2 applications have waited',
				'required'  => false,
				'body_only' => false,
			),
			'days'         => array(
				'means'     => __( 'The number of days they have waited longer than, from Settings, on the card Who is emailed.', 'wpcredits-program-manager' ),
				'example'   => '7 days',
				'required'  => false,
				'body_only' => false,
			),
			'applications' => array(
				'means'     => __( 'The applications, the oldest first, a line to each: the name, the kind, the day it came in and the link to open it. The email needs it, in its body.', 'wpcredits-program-manager' ),
				'example'   => static function () use ( $wpcpm_ago ) {
					$page = WPCPM_Mail_Templates::page_of_type( WPCPM_Mail_Catalog::TYPE_ADMIN );
					$page = '' !== $page ? $page : home_url( '/' );

					return 'Example University, institution, since ' . $wpcpm_ago( 20 ) . ': ' . $page . "\r\n"
						. 'Casey Example, mentor, since ' . $wpcpm_ago( 10 ) . ': ' . $page;
				},
				'required'  => true,
				'body_only' => true,
			),
		),
	),
);
