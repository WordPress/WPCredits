<?php
/**
 * The questions the Administrator Dashboard's sponsor cards ask the sponsors' store about a test company, for a suite
 * whose store is a stand-in: `WPCPM_Sponsors_Index::is_test()`, `is_test_name()`, `first_real()` and `mark()`. The real
 * ones are pinned in bin/test-sponsors-store.php, which holds these answers to the class's own, and
 * bin/test-test-institutions.php holds the rule for a name to the real body.
 *
 * @package WPCreditsProgramManager
 */

trait WPCPM_Test_Sponsor_Marks {
	public static function is_test( $sponsor ) {
		$row = is_array( $sponsor ) ? $sponsor : self::row( (string) $sponsor );

		return is_array( $row ) && ! empty( $row['test'] );
	}
	public static function is_test_name( $name ) {
		$name    = trim( (string) $name );
		$matched = preg_match( '/^TEST(?![\p{L}\p{N}])/u', $name );

		if ( false !== $matched ) {
			return 1 === $matched;
		}

		return 0 === strncmp( $name, 'TEST', 4 ) && ( 4 === strlen( $name ) || 1 !== preg_match( '/^[A-Za-z0-9]$/', $name[4] ) );
	}
	private static function is_test_company( string $company ): bool {
		return self::is_key( $company ) ? self::is_test( $company ) : self::is_test_name( $company );
	}
	public static function first_real( array $rows, string $field ) {
		foreach ( $rows as $key => $row ) {
			if ( ! self::is_test_company( (string) ( $row[ $field ] ?? '' ) ) ) {
				return $key;
			}
		}

		return array_key_first( $rows );
	}
	public static function mark( string $company ): string {
		return self::is_test_company( $company ) ? ' <span class="wpcpm-badge wpcpm-badge--test">Test</span>' : '';
	}
}
