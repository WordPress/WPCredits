<?php
/**
 * Administrator Dashboard - the Email log: every email the site tried to send in the last 30 days.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page at `?wpcpm_view=emails&wpcpm_emails=log`, which `WPCPM_Emails_View` opens.
 *
 * It answers "did this email go out, and to whom": the newest first, 20 rows a page, each with the person, the email and
 * its status. `WPCPM_Mail_Log` keeps the rows and finds them; this class reads what is asked for, and draws. The log
 * keeps no email's text, so none can be shown or searched here.
 *
 * An address and a name are shown whole: the page is the Administrators', and "to whom" is the question it answers.
 */
final class WPCPM_Email_Log_View {

	/** The start of each argument the list reads: `_page` and `_rows` are `WPCPM_List_State`'s, the rest are below. */
	const PREFIX = 'wpcpm_log';

	/** What the list can be narrowed by, a field's key => its argument, in the order the addresses write them. */
	const ARGS = array(
		'find'   => 'wpcpm_log_find',
		'email'  => 'wpcpm_log_email',
		'status' => 'wpcpm_log_status',
		'area'   => 'wpcpm_log_area',
		'type'   => 'wpcpm_log_type',
		'when'   => 'wpcpm_log_when',
		'from'   => 'wpcpm_log_from',
		'to'     => 'wpcpm_log_to',
	);

	/** The When choice that reads the two dates. Dates that are given mean it, so no address has to hold it. */
	const WHEN_RANGE = 'range';

	/**
	 * Draw the page. `WPCPM_Emails_View::render()` asked who reads it.
	 *
	 * @param array $frame What the dashboard gives the view, as `WPCPM_Emails_View::render()` takes it.
	 */
	public static function render( array $frame ): void {
		$ready = WPCPM_Mail_Log::exists();
		$lede  = $ready ? sprintf(
			/* translators: %d: days kept. */
			__( 'Every email the site tried to send in the last %d days, newest first.', 'wpcredits-program-manager' ),
			WPCPM_Mail_Log::KEEP_DAYS
		) : '';

		WPCPM_Emails_View::render_head( $frame, esc_html__( 'Emails', 'wpcredits-program-manager' ), trim( esc_html( $lede ) . ' ' . WPCPM_Guide_Jobs::link( 'email-log', __( 'Email log', 'wpcredits-program-manager' ) ) ) );
		WPCPM_Emails_View::render_links( WPCPM_Emails_View::PAGE_LOG );

		if ( ! $ready ) {
			echo WPCPM_Dashboard_Card::message( 'warning', __( 'The email log is not ready yet. It is created the next time a page of the site loads; if this stays, tell the person who maintains the site.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().

			return;
		}

		WPCPM_Mail_Log::maybe_purge();

		$asked = self::asked();
		$state = WPCPM_List_State::read( self::PREFIX, array(), '', 'asc', null, get_current_user_id() );
		$page  = self::page( $asked, $state );

		$fields = self::fields( $asked );

		self::render_narrow( $asked, $page, $fields );

		if ( array() === $page['rows'] ) {
			echo WPCPM_UI::none_found( __( 'No email matches.', 'wpcredits-program-manager' ), self::said( $asked, $fields ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		self::render_rows( $page['rows'] );

		$address = static function ( array $args ) use ( $asked ): string {
			return self::url( $asked, $args );
		};

		echo WPCPM_List_State::paging( __( 'Email log, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::paging().
	}

	/*
	 * What is asked for
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the list is narrowed to, as the address asks for it.
	 *
	 * It holds what is applied and nothing else, so the fields, the choices under them and every link say what the rows
	 * are: a value no field offers is none, and so is a date that is not one. Dates that are given count whatever When was,
	 * and When says The dates given; with none given it does not.
	 *
	 * @return string[] Each key of ARGS => its value, '' for one that narrows nothing.
	 */
	private static function asked(): array {
		$asked = array();

		foreach ( self::ARGS as $key => $arg ) {
			$asked[ $key ] = in_array( $key, array( 'find', 'from', 'to' ), true ) ? trim( WPCPM_Request::text( $arg ) ) : WPCPM_Request::key( $arg );
		}

		return self::checked( $asked );
	}

	/**
	 * The log's address, narrowed: what a link of another page leads to, and what an old address of the log does.
	 *
	 * @param string[] $asked Some keys of ARGS => the value, cleaned; one that narrows nothing is dropped, as from the
	 *                        page's own address.
	 * @return string Not escaped.
	 */
	public static function address( array $asked = array() ): string {
		return self::url( self::checked( $asked + array_fill_keys( array_keys( self::ARGS ), '' ) ) );
	}

	/**
	 * What of a choice is applied. Two dates given the wrong way round are read as the days between them.
	 *
	 * @param string[] $asked Each key of ARGS => the value given.
	 * @return string[] The same keys, '' for one that narrows nothing.
	 */
	private static function checked( array $asked ): array {
		foreach ( self::choices() as $key => $options ) {
			$asked[ $key ] = isset( $options[ $asked[ $key ] ] ) ? $asked[ $key ] : '';
		}

		$dates         = self::range( self::WHEN_RANGE, $asked['from'], $asked['to'] );
		$asked['from'] = '' === $dates['from'] ? '' : $asked['from'];
		$asked['to']   = '' === $dates['to'] ? '' : $asked['to'];

		// Given the wrong way round, the two change places: written year first, the earlier day is the smaller text.
		if ( '' !== $asked['to'] && $asked['from'] > $asked['to'] ) {
			list( $asked['from'], $asked['to'] ) = array( $asked['to'], $asked['from'] );
		}

		if ( '' !== $asked['from'] . $asked['to'] ) {
			$asked['when'] = self::WHEN_RANGE;
		} elseif ( self::WHEN_RANGE === $asked['when'] ) {
			$asked['when'] = '';
		}

		return $asked;
	}

	/**
	 * The page's address with some of what is asked for.
	 *
	 * @param string[] $asked `asked()`, or part of it.
	 * @param array    $more  `WPCPM_List_State::args()`: the page and its rows.
	 * @return string Not escaped.
	 */
	private static function url( array $asked = array(), array $more = array() ): string {
		$args = array();

		foreach ( self::ARGS as $key => $arg ) {
			$args[ $arg ] = $asked[ $key ] ?? '';
		}

		if ( self::WHEN_RANGE === $args[ self::ARGS['when'] ] ) {
			$args[ self::ARGS['when'] ] = '';
		}

		return WPCPM_Emails_View::url( WPCPM_Emails_View::PAGE_LOG, '', false, $args + $more );
	}

	/**
	 * The rows of the page asked for, and where they stand in the whole list. The log reads one page from the database, so
	 * a page past the last is asked for again, as the last.
	 *
	 * @param string[] $asked `asked()`.
	 * @param array    $state `WPCPM_List_State::read()`.
	 * @return array What `WPCPM_List_State::slice()` answers for a list held in memory.
	 */
	private static function page( array $asked, array $state ): array {
		$range   = self::range( $asked['when'], $asked['from'], $asked['to'] );
		$filters = array(
			'search'         => $asked['find'],
			'module'         => $asked['area'],
			'recipient_type' => $asked['type'],
			'status'         => $asked['status'],
			'template'       => $asked['email'],
			'from'           => $range['from'],
			'to'             => $range['to'],
		);
		$size    = (int) $state['size'];
		$page    = (int) $state['page'];
		$found   = WPCPM_Mail_Log::find( $filters, $page, $size );
		$pages   = max( 1, (int) ceil( $found['total'] / $size ) );

		if ( $page > $pages ) {
			$page  = $pages;
			$found = WPCPM_Mail_Log::find( $filters, $page, $size );
		}

		$start = ( $page - 1 ) * $size;

		return array(
			'rows'  => $found['rows'],
			'page'  => $page,
			'pages' => $pages,
			'total' => $found['total'],
			'from'  => $found['total'] > 0 ? $start + 1 : 0,
			'to'    => $start + count( $found['rows'] ),
		);
	}

	/**
	 * The UTC bounds of a When choice, counted in the site's time zone.
	 *
	 * @param string $when '' (the 30 days kept), 'today', '7', '30' or 'range'.
	 * @param string $from For 'range': a Y-m-d local date, from its midnight.
	 * @param string $to   For 'range': a Y-m-d local date, to the next midnight.
	 * @param int    $now  The time; 0 for now.
	 * @return array{from:string,to:string}
	 */
	public static function range( $when, $from = '', $to = '', $now = 0 ): array {
		$now  = $now ? (int) $now : time();
		$zone = wp_timezone();
		$utc  = new DateTimeZone( 'UTC' );
		$out  = array(
			'from' => '',
			'to'   => '',
		);

		switch ( (string) $when ) {
			case 'today':
				$day         = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->setTime( 0, 0 );
				$out['from'] = $day->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
				break;
			case '7':
			case '30':
				$out['from'] = gmdate( 'Y-m-d H:i:s', $now - (int) $when * DAY_IN_SECONDS );
				break;
			case 'range':
				foreach ( array(
					'from' => $from,
					'to'   => $to,
				) as $key => $date ) {
					$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, $zone );

					if ( false === $parsed || $parsed->format( 'Y-m-d' ) !== (string) $date ) {
						continue;
					}

					$parsed      = 'to' === $key ? $parsed->modify( '+1 day' ) : $parsed;
					$out[ $key ] = $parsed->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
				}
				break;
		}

		return $out;
	}

	/**
	 * The Email filter's choices: "Every email" first, then every email the catalog names and "Other
	 * email", A to Z as the Viewing as lists are (`WPCPM_Dashboards::compare_names()`).
	 *
	 * @return array<string,string> Value to label.
	 */
	public static function email_options(): array {
		$labels = array();

		foreach ( WPCPM_Mail_Catalog::emails() as $id => $entry ) {
			$labels[ $id ] = $entry['label'];
		}

		$labels[ WPCPM_Mail_Catalog::OTHER ] = WPCPM_Mail_Catalog::label( WPCPM_Mail_Catalog::OTHER );

		uasort( $labels, array( 'WPCPM_Dashboards', 'compare_names' ) );

		return array( '' => __( 'Every email', 'wpcredits-program-manager' ) ) + $labels;
	}

	/**
	 * What each field that is a list offers, a field's key => value => label. The value '' narrows nothing.
	 *
	 * @return array[]
	 */
	private static function choices(): array {
		$all = array( '' => __( 'All', 'wpcredits-program-manager' ) );

		return array(
			'email'  => self::email_options(),
			'status' => $all + array(
				WPCPM_Mail_Log::STATUS_SENT        => WPCPM_Mail_Log::status_label( WPCPM_Mail_Log::STATUS_SENT ),
				WPCPM_Mail_Log::STATUS_FAILED      => WPCPM_Mail_Log::status_label( WPCPM_Mail_Log::STATUS_FAILED ),
				WPCPM_Mail_Log::STATUS_UNCONFIRMED => WPCPM_Mail_Log::status_label( WPCPM_Mail_Log::STATUS_UNCONFIRMED ),
				WPCPM_Mail_Log::FILTER_TEST        => __( 'Test', 'wpcredits-program-manager' ),
			),
			'when'   => array(
				''               => __( 'Any time', 'wpcredits-program-manager' ),
				'today'          => __( 'Today', 'wpcredits-program-manager' ),
				'7'              => __( 'The last 7 days', 'wpcredits-program-manager' ),
				'30'             => __( 'The last 30 days', 'wpcredits-program-manager' ),
				self::WHEN_RANGE => __( 'The dates given', 'wpcredits-program-manager' ),
			),
			'area'   => array( '' => __( 'Every area', 'wpcredits-program-manager' ) ) + WPCPM_Mail_Catalog::modules(),
			'type'   => $all + WPCPM_Mail_Catalog::types(),
		);
	}

	/*
	 * What the page draws
	 * --------------------------------------------------------------------
	 */

	/**
	 * The fields that narrow the list, the two dates last, right after When.
	 *
	 * @param string[] $asked `asked()`.
	 * @return array[] By key, as `WPCPM_UI::field()` takes them.
	 */
	private static function fields( array $asked ): array {
		$labels  = array(
			'find'   => __( 'Person or subject', 'wpcredits-program-manager' ),
			'email'  => __( 'Email', 'wpcredits-program-manager' ),
			'status' => __( 'Status', 'wpcredits-program-manager' ),
			'area'   => __( 'Area', 'wpcredits-program-manager' ),
			'type'   => __( 'Recipient type', 'wpcredits-program-manager' ),
			'when'   => __( 'When', 'wpcredits-program-manager' ),
			'from'   => __( 'From date', 'wpcredits-program-manager' ),
			'to'     => __( 'To date', 'wpcredits-program-manager' ),
		);
		$choices = self::choices();
		$fields  = array();

		foreach ( $labels as $key => $label ) {
			$fields[ $key ] = array(
				'key'   => $key,
				'id'    => 'wpcpm-log-' . $key,
				'name'  => self::ARGS[ $key ],
				'label' => $label,
				'type'  => 'find' === $key ? 'search' : ( isset( $choices[ $key ] ) ? 'select' : 'date' ),
				'value' => $asked[ $key ],
			);

			if ( isset( $choices[ $key ] ) ) {
				$fields[ $key ]['options'] = $choices[ $key ];
			}
		}

		// The one long list: a field to type in and pick from, and a plain select without the script.
		$fields['email']['type'] = 'combo';
		$fields['email']['find'] = __( 'Type to find an email', 'wpcredits-program-manager' );
		$fields['email']['none'] = __( 'No email has that name.', 'wpcredits-program-manager' );
		/* translators: %s: how many emails the Email filter's list shows, as a number. */
		$fields['email']['count'] = __( 'Emails in the list: %s', 'wpcredits-program-manager' );

		foreach ( array( 'from', 'to' ) as $key ) {
			$fields[ $key ]['words'] = WPCPM_Dates::day( $asked[ $key ] );
		}

		return $fields;
	}

	/**
	 * The fields whose choices are said in words: the two dates say what "The dates given" does, and it goes with them.
	 *
	 * @param string[] $asked  `asked()`.
	 * @param array[]  $fields `fields()`.
	 * @return array[]
	 */
	private static function said( array $asked, array $fields ): array {
		return self::WHEN_RANGE === $asked['when'] ? array_diff_key( $fields, array( 'when' => '' ) ) : $fields;
	}

	/**
	 * The fields that narrow the list, what the statuses mean, how many emails match, and what is chosen.
	 *
	 * The two dates stand together under one name.
	 *
	 * @param string[] $asked  `asked()`.
	 * @param array    $page   `page()`'s.
	 * @param array[]  $fields `fields()`.
	 */
	private static function render_narrow( array $asked, array $page, array $fields ): void {
		$chosen = WPCPM_UI::chosen(
			self::said( $asked, $fields ),
			static function ( $key ) use ( $asked ) {
				return self::url( array_diff_key( $asked, array( $key => '' ) ) );
			},
			self::url()
		);
		/* translators: %s: number of emails. */
		$count = sprintf( _n( '%s email matches.', '%s emails match.', $page['total'], 'wpcredits-program-manager' ), number_format_i18n( $page['total'] ) );
		$dates = '<div class="wpcpm-emails__dates" role="group" aria-labelledby="wpcpm-log-dates"><p class="wpcpm-emails__dates-name" id="wpcpm-log-dates">' . esc_html__( 'Dates', 'wpcredits-program-manager' ) . '</p>'
			. WPCPM_UI::field( $fields['from'] ) . WPCPM_UI::field( $fields['to'] ) . '</div>';

		echo '<form method="get" role="search">' . WPCPM_UI::hidden_fields( self::url(), array() ) . WPCPM_UI::narrow( array_diff_key( $fields, array_flip( array( 'from', 'to' ) ) ), $dates ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and above.
		echo self::statuses( $asked['status'], $page['rows'] ) . WPCPM_UI::list_head( $count ) . $chosen; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * What the statuses mean, once each, under the field that asks for one: those of the rows shown and the one asked for.
	 *
	 * @param string  $asked The status asked for, or ''.
	 * @param array[] $rows  The rows shown.
	 * @return string Escaped markup; '' when there is none to explain.
	 */
	private static function statuses( string $asked, array $rows ): string {
		$means = array(
			WPCPM_Mail_Log::STATUS_SENT        => __( 'the site passed the email on, which does not mean it reached the inbox.', 'wpcredits-program-manager' ),
			WPCPM_Mail_Log::STATUS_FAILED      => __( 'the email was not sent. Where a reason came back, its row gives it.', 'wpcredits-program-manager' ),
			WPCPM_Mail_Log::STATUS_UNCONFIRMED => __( 'the site handed the email over and got no word back.', 'wpcredits-program-manager' ),
		);
		$shown = array_merge( array( $asked ), array_column( $rows, 'status' ) );
		$says  = array();

		foreach ( $means as $status => $meaning ) {
			if ( in_array( $status, $shown, true ) ) {
				/* translators: 1: an email's status, such as "Failed", 2: what it means, such as "the email was not sent." */
				$says[] = sprintf( esc_html__( '%1$s: %2$s', 'wpcredits-program-manager' ), '<strong>' . esc_html( WPCPM_Mail_Log::status_label( $status ) ) . '</strong>', esc_html( $meaning ) );
			}
		}

		return array() === $says ? '' : WPCPM_UI::intro( '', 'muted', '', implode( ' ', $says ), 'wpcpm-emails__statuses' );
	}

	/**
	 * One page of the log, a row an email.
	 *
	 * @param array[] $rows `WPCPM_Mail_Log::find()`'s rows.
	 */
	private static function render_rows( array $rows ): void {
		$columns = array(
			array(
				'key'    => 'when',
				'label'  => __( 'When', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
				'width'  => '15%',
			),
			array(
				'key'   => 'to',
				'label' => __( 'To', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'width' => '25%',
			),
			array(
				'key'   => 'email',
				'label' => __( 'Email', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			array(
				'key'   => 'area',
				'label' => __( 'Area', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'width' => '15%',
			),
			array(
				'key'   => 'status',
				'label' => __( 'Status', 'wpcredits-program-manager' ),
				'kind'  => 'text',
				'joins' => true,
				'width' => '19%',
			),
		);

		// One query for the accounts the page names, so that each row finds its own in the cache.
		$accounts = array_values( array_unique( array_filter( array_map( 'intval', array_column( $rows, 'user_id' ) ) ) ) );

		if ( $accounts && function_exists( 'cache_users' ) ) {
			cache_users( $accounts );
		}

		$out = WPCPM_UI::table_open(
			$columns,
			array(
				'caption' => __( 'Emails sent', 'wpcredits-program-manager' ),
				'fixed'   => true,
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], esc_html( wp_date( 'j M Y, H:i', (int) strtotime( $row['sent_at'] . ' UTC' ) ) ) )
				. WPCPM_UI::cell( $columns[1], self::person( $row ) )
				. WPCPM_UI::cell( $columns[2], self::email( $row ) )
				. WPCPM_UI::cell( $columns[3], self::area( $row ) )
				. WPCPM_UI::cell( $columns[4], self::status( $row ) )
				. WPCPM_UI::row_close();
		}

		echo '<div class="wpcpm-emails__log">' . $out . WPCPM_UI::table_close() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and below.
	}

	/**
	 * Who an email went to: the person's name at the time, linked to where their account is now, and the address under it;
	 * the address alone when no name was kept.
	 *
	 * @param array $row The row.
	 * @return string Escaped markup.
	 */
	private static function person( array $row ): string {
		$address = WPCPM_UI::address( (string) $row['to_email'] );

		if ( '' === (string) $row['to_name'] ) {
			return $address;
		}

		$name = WPCPM_UI::breakable( (string) $row['to_name'] );
		$link = self::account_link( $row );

		return ( '' === $link ? $name : '<a href="' . esc_url( $link ) . '">' . $name . '</a>' ) . WPCPM_UI::cell_sub( '', $address );
	}

	/**
	 * Which email it was, and its subject as sent.
	 *
	 * @param array $row The row.
	 * @return string Escaped markup.
	 */
	private static function email( array $row ): string {
		$subject = '' === (string) $row['subject'] ? esc_html__( 'Not recorded', 'wpcredits-program-manager' ) : WPCPM_UI::breakable( (string) $row['subject'] );

		return esc_html( WPCPM_Mail_Catalog::label( (string) $row['template'] ) ) . WPCPM_UI::cell_sub( '', $subject );
	}

	/**
	 * The area of the program that sent it, and the kind of person it went to as the account said then.
	 *
	 * @param array $row The row.
	 * @return string Escaped markup.
	 */
	private static function area( array $row ): string {
		$areas = WPCPM_Mail_Catalog::modules();
		$types = WPCPM_Mail_Catalog::types();

		return esc_html( $areas[ $row['module'] ] ?? $areas[ WPCPM_Mail_Catalog::MODULE_OTHER ] )
			. WPCPM_UI::cell_sub( $types[ $row['recipient_type'] ] ?? __( 'Not recorded', 'wpcredits-program-manager' ) );
	}

	/**
	 * What became of it: a failure red and one nobody confirmed amber, each in words; the Test mark; and WordPress's own
	 * message for a failure.
	 *
	 * @param array $row The row.
	 * @return string Escaped markup.
	 */
	private static function status( array $row ): string {
		$tones = array(
			WPCPM_Mail_Log::STATUS_FAILED      => 'red',
			WPCPM_Mail_Log::STATUS_UNCONFIRMED => 'amber',
		);
		$words = WPCPM_Mail_Log::status_label( $row['status'] );
		$out   = isset( $tones[ $row['status'] ] ) ? WPCPM_UI::tag( $words, $tones[ $row['status'] ] ) : esc_html( $words );

		if ( ! empty( $row['is_test'] ) ) {
			$out .= ' ' . WPCPM_UI::tag( __( 'Test', 'wpcredits-program-manager' ) );
		}

		return $out . ( '' === (string) $row['error'] ? '' : WPCPM_UI::cell_sub( '', WPCPM_UI::breakable( (string) $row['error'] ) ) );
	}

	/**
	 * The link behind the person's name: empty while no account is attached or the account is gone,
	 * the person's own page where the dashboard has one, else their row on the Accounts tab of their
	 * audience's screen where the account holds a program role, and the user editor where it holds none.
	 *
	 * **The screen is the role the account holds now, not the type the row was recorded under.** A
	 * row keeps the type the recipient had when the email went out (`WPCPM_Mail_Capture::type_of()`
	 * wrote it), so a student who has since become a mentor, and holds the student role no longer,
	 * has rows recorded as Student; the Students screen's Accounts tab no longer lists that person,
	 * so a link there would land on an empty search. The link asks the same method for the type again,
	 * with the recorded one as the audience to keep: it answers the recorded type while the account
	 * still holds that role, else the first role it holds (Student, Mentor, Institution, Sponsor,
	 * then Administrator, which the method also answers for an account that holds only the program's
	 * capability), else Other. The last two have no screen and fall back to the user editor.
	 *
	 * **An Administrator is on no screen of the plugin.** Their accounts are WordPress's own, so the
	 * link opens the account in the user editor, where its roles are.
	 *
	 * **The search is the account's current email address.** An address belongs to one account, so
	 * the person is on the first page of the result, which a username does not promise: the Accounts
	 * tab matches a term anywhere in the username, the email or the name (the Students tab also in the
	 * institution, the Institutions and Sponsors tabs also in the name of the organization), so a
	 * username of a few letters can be held, or contained, by more accounts than a page lists. An
	 * address is matched as a term too, so an account whose address contains this one, such as the
	 * same name with a letter in front, is listed with it, but that is a rare extra row, far from
	 * filling a page. It is the address the account holds now and not the one the row was sent to,
	 * which the person may have changed since. It is encoded whole (`rawurlencode()`), because
	 * `add_query_arg()` sets a value as it is given and an address can hold a plus, which would be
	 * read as a space.
	 *
	 * The anchor is the accounts table's `LIST_ANCHOR`, written out here because this page does not load that table;
	 * bin/test-email-log-view.php holds the two equal.
	 *
	 * @param array $row The row.
	 * @return string
	 */
	public static function account_link( array $row ): string {
		if ( empty( $row['user_id'] ) ) {
			return '';
		}

		$user = get_user_by( 'id', (int) $row['user_id'] );

		if ( ! $user ) {
			return '';
		}

		$screens = array(
			WPCPM_Mail_Catalog::TYPE_STUDENT     => WPCPM_Admin_Redirects::PAGE_STUDENTS,
			WPCPM_Mail_Catalog::TYPE_MENTOR      => WPCPM_Admin_Redirects::PAGE_MENTORS,
			WPCPM_Mail_Catalog::TYPE_INSTITUTION => WPCPM_Admin_Redirects::PAGE_INSTITUTIONS,
			WPCPM_Mail_Catalog::TYPE_SPONSOR     => WPCPM_Admin_Redirects::PAGE_SPONSORS,
		);

		$type = WPCPM_Mail_Capture::type_of( $user, isset( $row['recipient_type'] ) ? (string) $row['recipient_type'] : '' );

		if ( ! isset( $screens[ $type ] ) ) {
			return (string) get_edit_user_link( (int) $user->ID );
		}

		if ( WPCPM_Mail_Catalog::TYPE_INSTITUTION === $type ) {
			return WPCPM_Admin_Redirects::institutions( 'accounts', array( 's' => (string) $user->user_email ), '', 'wpcpm-accounts-list' );
		}

		if ( WPCPM_Mail_Catalog::TYPE_STUDENT === $type ) {
			if ( WPCPM_Admin_Redirects::students_moved() && class_exists( 'WPCPM_Enrollments' ) ) {
				// The student's own page, by their enrollment's key, so no address stands in the browser's. An account with
				// no enrollment, by itself or by its address, is on no page of the dashboard.
				$key = self::enrollment_of( $user );

				return '' === $key
					? (string) get_edit_user_link( (int) $user->ID )
					: (string) add_query_arg( WPCPM_Administrators_Dashboard::ARG_ENROLLMENT, rawurlencode( $key ), WPCPM_Administrators_Dashboard::view_url( 'students' ) );
			}

			return WPCPM_Admin_Redirects::students( 'accounts', array( 's' => (string) $user->user_email ), 'wpcpm-accounts-list' );
		}

		if ( WPCPM_Mail_Catalog::TYPE_MENTOR === $type && WPCPM_Admin_Redirects::mentors_moved() ) {
			// The mentor's own page, by their record's key: the list is searched by the record's address, which need not
			// be the account's. An account with no record is on no page of the dashboard.
			$record = WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::for_user( (int) $user->ID ) );

			return null === $record
				? (string) get_edit_user_link( (int) $user->ID )
				: (string) add_query_arg( WPCPM_Administrators_Dashboard::ARG_MENTOR, rawurlencode( (string) $record['key'] ), WPCPM_Administrators_Dashboard::view_url( 'mentors' ) );
		}

		if ( WPCPM_Mail_Catalog::TYPE_SPONSOR === $type && WPCPM_Admin_Redirects::sponsors_moved() ) {
			// The page of the company the account acts for, at its people. An account that acts for no company is on no
			// company's page.
			$record = WPCPM_Sponsor_Members::sponsor_of( $user );

			return '' === $record ? (string) get_edit_user_link( (int) $user->ID ) : WPCPM_Sponsors::accounts_view_url( $record );
		}

		$args = array(
			'page' => $screens[ $type ],
			'tab'  => 'accounts',
			's'    => rawurlencode( (string) $user->user_email ),
		);

		return add_query_arg( $args, admin_url( 'admin.php' ) ) . '#wpcpm-accounts-list';
	}

	/**
	 * The enrollment a student's page opens at: the one they are in now, else the last they were in, the account's own or,
	 * for an account that has none, one held by its address.
	 *
	 * @param WP_User $user The student's account.
	 * @return string The enrollment's key, '' for none.
	 */
	private static function enrollment_of( WP_User $user ): string {
		$id = WPCPM_Enrollments::current_of( (int) $user->ID );

		if ( 0 === $id ) {
			$held = WPCPM_Enrollments::by_person( (int) $user->ID );
			$held = array() === $held ? WPCPM_Enrollments::by_email( (string) $user->user_email ) : $held;
			$id   = array() === $held ? 0 : (int) end( $held );
		}

		$record = 0 === $id ? null : WPCPM_Enrollments::get( $id );

		return null === $record ? '' : (string) $record['key'];
	}
}
