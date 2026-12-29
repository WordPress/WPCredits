<?php
/**
 * The Students gone quiet card's list as a file, and which of its groups is asked for whole.
 *
 * The card (`WPCPM_Administrators_Cards::render_quiet_students()`) draws the first rows of each Administrator's group;
 * the file holds every row the card's Administrator and country leave.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The quiet students' file.
 */
final class WPCPM_Quiet_Students {

	/** The address argument that asks for one group whole: its Administrator's account, 0 for the group of nobody. */
	const ARG_WHOLE = 'wpcpm_quiet_whole';

	/** The file's action on admin-post.php, and the key its nonce is made with. */
	const ACTION_CSV = 'wpcpm_quiet_csv';

	/**
	 * Hook the file's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * The group asked for whole.
	 *
	 * @return int|null Its Administrator's account, 0 for the group of nobody; null for none asked.
	 */
	public static function whole(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- How much to draw, a whole number or nothing; it changes nothing.
		$asked = isset( $_GET[ self::ARG_WHOLE ] ) && is_string( $_GET[ self::ARG_WHOLE ] ) ? $_GET[ self::ARG_WHOLE ] : '';

		return ctype_digit( $asked ) ? (int) $asked : null;
	}

	/**
	 * The form that asks for the list as a CSV file, with whose students the card shows.
	 *
	 * @param array<string, string> $work  `WPCPM_Work_Filter::args()`.
	 * @param int                   $total How many students the file holds, the test schools' left out, as the card says it.
	 * @param bool                  $cut   Whether the card draws only a part of them, which the button then says.
	 * @return string Escaped markup.
	 */
	public static function file_form( array $work, int $total = 0, bool $cut = false ): string {
		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( array( 'action' => self::ACTION_CSV ) + $work as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( $total, $cut ? 2 : 1 ) . '</form>';
	}

	/**
	 * Send the list as a CSV file: the nonce, the capability, then the rows the choices leave. It is a read.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$list = array( 'quiet_students' => WPCPM_Student_Flags::snapshot() );
		$list = WPCPM_Work_Filter::narrow( $list, WPCPM_Work_Filter::asked() )['quiet_students'];
		$body = WPCPM_Institution_Export::csv( self::matrix( (array) ( $list['rows'] ?? array() ) ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="quiet-students-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; each cell is quoted in csv().
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the headings, then a row a student, in the list's order, a test school's marked as the page marks it. Days are numbers and dates are days, so
	 * a spreadsheet sorts them.
	 *
	 * @param array[] $rows The snapshot's rows.
	 * @return array[]
	 */
	public static function matrix( array $rows ): array {
		$out  = array(
			array(
				__( 'Student', 'wpcredits-program-manager' ),
				__( 'Institution', 'wpcredits-program-manager' ),
				__( 'Administrator', 'wpcredits-program-manager' ),
				__( 'Mentor', 'wpcredits-program-manager' ),
				__( 'Days quiet', 'wpcredits-program-manager' ),
				__( 'Last seen', 'wpcredits-program-manager' ),
				__( 'What was seen', 'wpcredits-program-manager' ),
				__( 'Reminded', 'wpcredits-program-manager' ),
			),
		);
		$name = static function ( $account ): string {
			$user = (int) $account > 0 ? get_userdata( (int) $account ) : false;

			return $user ? (string) $user->display_name : '';
		};
		$day  = static function ( $time ): string {
			return (int) $time > 0 ? (string) wp_date( 'Y-m-d', (int) $time ) : '';
		};

		foreach ( $rows as $row ) {
			$school = trim( (string) get_user_meta( (int) $row['user_id'], WPCPM_Students_Sync::META_INSTITUTION, true ) );
			$index  = '' !== $school ? WPCPM_Institutions_Index::row( $school ) : null;

			$out[] = array(
				empty( $row['test'] ) ? (string) $row['name'] : WPCPM_Test_Institutions::labeled( (string) $row['name'] ),
				is_array( $index ) ? trim( (string) ( $index['name'] ?? '' ) ) : '',
				$name( $row['manager_id'] ?? 0 ),
				$name( $row['mentor_id'] ?? 0 ),
				(string) (int) $row['days'],
				$day( $row['last_at'] ?? 0 ),
				WPCPM_Administrators_Cards::quiet_seen( $row ),
				$day( $row['reminded_at'] ?? 0 ),
			);
		}

		return $out;
	}
}
