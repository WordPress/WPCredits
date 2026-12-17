<?php
/**
 * A child process's stdout and stderr, read as they come.
 *
 * A pipe holds 64 KB. A script that reads one of a process's pipes to its end before it reads the
 * other waits for ever on a process that fills the other one: the process, blocked writing there,
 * never closes the first. On 6 December 2026 the standards' dash scan matched a 3 MB line and
 * bin/test-tooling.php hung for two hours, twice, and bin/test-ui-rig.php read its php processes
 * the same way. Both read through this since, and bin/test-tooling.php checks that every script
 * under bin/ that opens a pipe for each stream does. A script that opens a single pipe, its stderr
 * sent along it with 2>&1, cannot wait this way and needs none of it.
 *
 * Loaded with `require_once __DIR__ . '/stubs/read-pipes.php';` from a suite's header.
 */

/**
 * Both streams, whole, once the process has closed them. Both pipes are closed here.
 *
 * @param resource $out The process's stdout pipe.
 * @param resource $err The process's stderr pipe.
 * @return array{0:string,1:string} What it wrote to stdout, and to stderr.
 */
function wpcpm_test_read_pipes( $out, $err ) {
	$read = array( 'out' => '', 'err' => '' );
	$open = array( 'out' => $out, 'err' => $err );

	foreach ( $open as $pipe ) {
		stream_set_blocking( $pipe, false );
	}

	while ( $open ) {
		$ready  = $open;
		$write  = null;
		$except = null;

		if ( false === stream_select( $ready, $write, $except, null ) ) {
			break;
		}

		foreach ( $ready as $name => $pipe ) {
			$chunk = fread( $pipe, 65536 );

			if ( false === $chunk || ( '' === $chunk && feof( $pipe ) ) ) {
				fclose( $pipe );
				unset( $open[ $name ] );
				continue;
			}

			$read[ $name ] .= $chunk;
		}
	}

	foreach ( $open as $pipe ) {
		fclose( $pipe );
	}

	return array( $read['out'], $read['err'] );
}
