<?php
/**
 * The options row the header notices are kept in, for the three statements `WPCPM_Notices::replace()` sends, each run as
 * one statement, as the database runs it. The row is `$GLOBALS['opts']['wpcpm_notices']`, which each suite keeps.
 *
 * - the read: the row's value and its checksum, or null when there is no row;
 * - the write: only while the row still has that checksum. It answers 1, or 0;
 * - the first write: only while there is no row. It answers 1, or 0.
 *
 * `prepare()` hands the statement on with its values beside it, so a statement is known by its exact words. One that is not
 * known is kept in `$unmodeled` and fails. `$meanwhile` holds what other requests do: each is played once, in the moment
 * between a read and the write after it. `$down` makes the read fail, as a lost connection does.
 *
 * Loaded with `require_once __DIR__ . '/stubs/notices-table.php';` from a suite's header.
 */

if ( ! function_exists( 'maybe_serialize' ) ) {
	function maybe_serialize( $v ) { return is_array( $v ) ? serialize( $v ) : $v; }
}
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) { return is_string( $v ) && 1 === preg_match( '/^a:\d+:\{/', $v ) ? unserialize( $v ) : $v; }
}
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $k, $group = '' ) { return false; }
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $k, $group = '' ) { return true; }
}

class WPCPM_Test_Notices_Table {

	public $options    = 'wp_options';
	public $posts      = 'wp_posts';
	public $postmeta   = 'wp_postmeta';
	public $last_error = '';

	/** @var array[] Every statement this stand-in does not know. */
	public $unmodeled = array();

	/** @var callable[] Other requests, one for each write to come. */
	public $meanwhile = array();

	/** @var bool Whether a read fails. */
	public $down = false;

	public function prepare( $sql, ...$args ) { return array( 'sql' => $sql, 'args' => $args ); }

	/** The row's value as the column holds it, or null for no row. */
	private function held( $name ) {
		return array_key_exists( $name, $GLOBALS['opts'] ) ? (string) maybe_serialize( $GLOBALS['opts'][ $name ] ) : null;
	}

	/** Play the next of the other requests. */
	public function play() {
		if ( $this->meanwhile ) { call_user_func( array_shift( $this->meanwhile ) ); }
	}

	public function get_row( $query ) {
		$this->last_error = $this->down ? 'MySQL server has gone away' : '';
		if ( $this->down ) { return null; }
		if ( 'SELECT option_value, MD5( option_value ) AS checksum FROM wp_options WHERE option_name = %s' !== $query['sql'] ) { return $this->unknown( $query, null ); }
		$held = $this->held( $query['args'][0] );
		return null === $held ? null : (object) array( 'option_value' => $held, 'checksum' => md5( $held ) );
	}

	public function query( $query ) {
		$this->last_error = '';
		$this->play();
		if ( 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND MD5( option_value ) = %s' === $query['sql'] ) {
			list( $value, $name, $checksum ) = $query['args'];
			$held                            = $this->held( $name );
			if ( null === $held || md5( $held ) !== $checksum || $held === $value ) { return 0; }
		} elseif ( "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES (%s, %s, 'yes')" === $query['sql'] ) {
			list( $name, $value ) = $query['args'];
			if ( null !== $this->held( $name ) ) { return 0; }
		} else {
			return $this->unknown( $query, false );
		}
		$GLOBALS['opts'][ $name ]   = maybe_unserialize( $value );
		$GLOBALS['written'][]       = $name;
		$GLOBALS['option_writes'][] = $name;
		return 1;
	}

	private function unknown( $query, $answer ) {
		$this->unmodeled[] = $query;
		return $answer;
	}
}
