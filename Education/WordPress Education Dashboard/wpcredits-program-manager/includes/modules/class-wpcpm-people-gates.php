<?php
/**
 * Who has a Student Report Card and who is a mentor, asked of the site's record, gate by gate.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The table of gates: each place that asks "is this a student" or "is this a mentor" has one row, and the row's rule
 * says which question the record answers there.
 *
 * - **A student gate** (`S1` to `S11`) has the rule `card` (`WPCPM_People::has_card()`: an enrollment at any state but
 *   Waiting for a decision and Spam), `record` (`WPCPM_People::is_student()`: a current or Graduated enrollment) or
 *   `role` (the question as it was asked before the record, `WPCPM_Students_Dashboard::is_student()`).
 * - **A mentor gate** (`M1` to `M10`) has the rule `mentor` (`WPCPM_People::is_mentor()`: an active mentor record) or
 *   `role` (`WPCPM_Mentors_Dashboard::is_mentor()`).
 *
 * Every row is `card` or `mentor`. A rule changes in this table and nowhere else.
 *
 * **The setting decides once.** `decides()` is the one place that asks whether the site keeps the record, and whether
 * the row is one a reader answers. With the setting off, or for a row that says `role` or a gate the table does not
 * hold, a caller asks the old function, as it always did: `WPCPM_Students_Dashboard::card_gate()` and
 * `WPCPM_Mentors_Dashboard::mentor_gate()` do that for it. `student()` and `mentor()` do not ask the mode.
 *
 * Reads only: no write, no email, no Airtable request, and the freeze of the record changes none of its answers.
 */
final class WPCPM_People_Gates {

	/**
	 * The table: gate => rule.
	 */
	private const GATES = array(
		'S1'  => 'card',
		'S2'  => 'card',
		'S3'  => 'card',
		'S4'  => 'card',
		'S5'  => 'card',
		'S6'  => 'card',
		'S7'  => 'card',
		'S8'  => 'card',
		'S9'  => 'card',
		'S10' => 'card',
		'S11' => 'card',
		'M1'  => 'mentor',
		'M2'  => 'mentor',
		'M3'  => 'mentor',
		'M4'  => 'mentor',
		'M5'  => 'mentor',
		'M6'  => 'mentor',
		'M7'  => 'mentor',
		'M8'  => 'mentor',
		'M9'  => 'mentor',
		'M10' => 'mentor',
	);

	/**
	 * The rule of a gate.
	 *
	 * @param mixed $gate A gate's name.
	 * @return string `card`, `record`, `mentor` or `role`; '' for a gate the table does not hold.
	 */
	public static function rule( $gate ): string {
		return is_string( $gate ) && isset( self::GATES[ $gate ] ) ? self::GATES[ $gate ] : '';
	}

	/**
	 * Whether the record answers for a gate: the site keeps the record, and the gate's row is one a reader answers.
	 *
	 * @param mixed $gate A gate's name.
	 * @return bool
	 */
	public static function decides( $gate ): bool {
		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return false;
		}

		$rule = self::rule( $gate );

		return '' !== $rule && 'role' !== $rule;
	}

	/**
	 * A student gate's answer from the record.
	 *
	 * @param mixed            $gate A gate's name.
	 * @param int|WP_User|null $user An account; null for the current one.
	 * @return bool
	 */
	public static function student( $gate, $user = null ): bool {
		switch ( self::rule( $gate ) ) {
			case 'card':
				return WPCPM_People::has_card( $user );

			case 'record':
				return WPCPM_People::is_student( $user );

			default:
				return false;
		}
	}

	/**
	 * A mentor gate's answer from the record.
	 *
	 * @param mixed            $gate A gate's name.
	 * @param int|WP_User|null $user An account; null for the current one.
	 * @return bool
	 */
	public static function mentor( $gate, $user = null ): bool {
		return 'mentor' === self::rule( $gate ) && WPCPM_People::is_mentor( $user );
	}
}
