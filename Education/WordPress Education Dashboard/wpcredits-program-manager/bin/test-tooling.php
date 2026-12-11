<?php
/**
 * Do the scripts under bin/ behave the way a gate has to behave?
 *
 * The three checked here are the ones another script, a hook or a release step is meant to be
 * able to call, and the deep check of 7 September 2026 found all three unusable as gates:
 *
 * - `bin/build` assigned a version from a pipeline ending in `grep -m1` under
 *   `set -euo pipefail`, so a grep that matched nothing aborted the script at that line: no
 *   "built" line, no error, exit 1, and a zip left on disk (FSUIT-10);
 * - `bin/check-standards.sh` ended with phpcs itself, and phpcs exits 2 whenever it reports
 *   anything at all, warnings included, so a clean tree failed the check (FSUIT-11);
 * - `bin/check-spelling.php` read the interface strings out of PHP but not the block titles
 *   and descriptions the inserter shows, which are translated the same way (FSUIT-12).
 *
 * A section checks that the checkers keep to this branch's own tree. Other branches' linked
 * worktrees can sit inside the checkout, under the git-ignored `.worktrees/`, and on 28 September
 * 2026 one of them made `bin/check-references.php` report 84 problems that were the other branch's
 * code checked against this branch's classes, and ran phpcs out of memory, so neither the dead
 * annotations check nor the standards could run at all. And that a tree which is itself such a
 * worktree checks its own files: the skips first matched the whole path, so from a worktree they
 * left out every file of it and the checks went green over nothing, and the build named its zip's
 * folder after the worktree's folder, not the plugin's slug.
 *
 * A section checks that the references check reads a trait the way PHP does: its methods are the
 * methods of each class that uses it, and its `self::` and `static::` name that class, so a constant
 * the trait reads is checked in each class that uses it, but for a method the class replaces, unless
 * the class keeps the trait's under another name with `as`, which it then still runs. The audience
 * screens share their plumbing as a trait, and a check that read only classes flagged each module's
 * call to it and never checked the trait's own references.
 *
 * The first section checks this suite's own runner. It read a command's stdout to the end before
 * reading any of its stderr, so a command that wrote more to stderr than a pipe holds waited for a
 * reader that was waiting for it: on 6 December 2026 the standards' dash scan matched a 3 MB line
 * and the suite hung for two hours, twice.
 *
 * The last checks that the suites can run on PHP 7.4, the oldest PHP the plugin supports. A suite
 * that reaches a private or protected method through reflection has to make it accessible first
 * before PHP 8.1, which refuses the call otherwise; since 8.1 the step does nothing, so a suite
 * missing it passes on the PHP here and throws on 7.4, as three did until September 2026. There is
 * no PHP 7.4 here to run them on, so the suites' source is read for it.
 *
 * phpcs is stood in for rather than run: the real thing takes twelve seconds over this plugin
 * and is not installed everywhere, while what is under test is the script's arithmetic on the
 * counts, not phpcs's opinion. The stand-in writes the summary report phpcs would write and
 * exits 2 the way phpcs does, which is the whole point of the finding.
 *
 * Run from the plugin root:  php bin/test-tooling.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/read-pipes.php';

$root = dirname( __DIR__ );

// The scratch tree, under this run's own folder (bin/stubs/temp-dir.php): the probe zips, the
// stand-in phpcs and the trees the spelling check reads all go with it when the run ends.
$scratch = wpcpm_test_temp_dir() . 'scratch';

$fail = 0;

/**
 * One assertion.
 *
 * @param string $label    What is being asked.
 * @param mixed  $actual   What happened.
 * @param mixed  $expected What should have happened.
 */
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * Run a command and hand back its status and both streams.
 *
 * @param string $command Shell command, run from the plugin root.
 * @return array{status:int,out:string,err:string}
 */
function run( $command ) {
	$pipes = array();
	$proc  = proc_open(
		$command,
		array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
		$pipes,
		dirname( __DIR__ )
	);

	if ( ! is_resource( $proc ) ) {
		return array( 'status' => -1, 'out' => '', 'err' => 'could not start' );
	}

	// Both streams are read as they come (bin/stubs/read-pipes.php): read one to its end before the
	// other, and the dash scan's 3 MB line hung this suite for two hours on 6 December 2026.
	list( $out, $err ) = wpcpm_test_read_pipes( $pipes[1], $pipes[2] );

	return array( 'status' => proc_close( $proc ), 'out' => $out, 'err' => $err );
}

/**
 * Write a file, making its directory first.
 *
 * @param string $path     Absolute path.
 * @param string $contents What to write.
 */
function put( $path, $contents ) {
	if ( ! is_dir( dirname( $path ) ) ) {
		mkdir( dirname( $path ), 0777, true );
	}
	file_put_contents( $path, $contents );
}

mkdir( $scratch, 0777, true );

/* ---- This suite's own runner ---------------------------------------------- */

echo "=== This suite's own runner ===\n";

// A command that writes 200,000 bytes to stderr, more than a pipe holds, and then one word to stdout.
// A runner that waits for stdout to end before it reads stderr never gets that word, and the command
// never ends, so a watchdog stops the command after 20 seconds and the check fails instead of hanging.
// The shell around it sends its own words elsewhere (its notice of the stopped command would wait on
// the same full pipe), and the watchdog holds neither stream, so a sound runner is not kept waiting.
$writer = escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'fwrite( STDERR, str_repeat( "x", 200000 ) ); echo "out";' );
$loud   = run( 'exec 3>&2 2>/dev/null; ' . $writer . ' 2>&3 3>&- & p=$!; ( sleep 20; kill $p ) >/dev/null 2>&1 3>&- & w=$!; wait $p; s=$?; kill $w; exit $s' );

ck( 'the runner reads both streams as they come, so a command that writes more to stderr than a pipe holds still finishes, with all of both',
	array( $loud['status'], strlen( $loud['err'] ), $loud['out'] ),
	array( 0, 200000, 'out' ) );

// And every script under bin/ that opens a pipe for stderr as well as stdout reads them through the one
// reader in bin/stubs/read-pipes.php. On 6 December 2026 bin/test-ui-rig.php read them one after the
// other as well. A script that opens a single pipe, its stderr sent along it with 2>&1, cannot wait this way.
$one_after_other = array();
foreach ( glob( $root . '/bin/*.php' ) as $script ) {
	$source = (string) file_get_contents( $script );
	if ( 1 === preg_match( "/1 => array\( 'pipe', 'w' \),\s*2 => array\( 'pipe', 'w' \)/", $source ) && 1 !== preg_match( "/(?<!')wpcpm_test_read_pipes\(/", $source ) ) {
		$one_after_other[] = basename( $script );
	}
}

ck( 'and every script under bin/ that opens a pipe for each stream, this suite among them, reads them through the shared reader',
	$one_after_other,
	array() );

/* ---- bin/build ----------------------------------------------------------- */

echo "\n=== bin/build ===\n";

$zip     = $scratch . '/probe.zip';
$built   = run( 'bash bin/build ' . escapeshellarg( $zip ) . ' 2>&1' );
$header  = (string) file_get_contents( $root . '/wpcredits-program-manager.php' );
$version = preg_match( '/^ \* Version:\s*(.+)$/m', $header, $m ) ? trim( $m[1] ) : 'no version in the plugin header';

ck( 'a build of this tree succeeds', array( $built['status'], is_file( $zip ) ), array( 0, true ) );
ck( 'and says what it built, from inside the archive', array(
	false !== strpos( $built['out'], 'built ' . $zip ),
	false !== strpos( $built['out'], 'top-level: wpcredits-program-manager' ),
	false !== strpos( $built['out'], 'version inside: ' . $version ),
), array( true, true, true ) );

// The translation template is for translators and the tools that make translations from it:
// WordPress loads a plugin's compiled translations and never reads its .pot, so .distignore keeps it
// out of the zip. Read from the archive itself, and only once it lists something, so a zip that was
// never written cannot pass.
$listed = run( 'unzip -Z1 ' . escapeshellarg( $zip ) );

ck( 'the zip carries no translation template', array(
	$listed['status'],
	'' !== trim( $listed['out'] ),
	array_values( preg_grep( '/\.pot$/', explode( "\n", $listed['out'] ) ) ),
), array( 0, true, array() ) );

// The finding: a zip that cannot be written left the script dead with nothing said. Anything
// that goes wrong has to reach the person who ran it, on stderr, with a non-zero status.
$nowhere = run( 'bash bin/build ' . escapeshellarg( $scratch . '/no/such/directory/probe.zip' ) );

ck( 'a target it cannot write fails, loudly', array(
	0 !== $nowhere['status'],
	'' !== trim( $nowhere['err'] ),
	false !== strpos( $nowhere['err'], 'ERROR' ),
), array( true, true, true ) );

// The mechanism the fix rests on: under `set -e` with `pipefail`, an assignment from a
// pipeline whose grep matches nothing aborts the script, so the line after it can never run.
// That is what made the style.css fallback dead code, and what `|| true` undoes.
$aborts  = run( 'bash -c ' . escapeshellarg( 'set -euo pipefail; v="$(echo | grep -m1 -E "^NOPE")"; echo reached' ) );
$reaches = run( 'bash -c ' . escapeshellarg( 'set -euo pipefail; v="$(echo | grep -m1 -E "^NOPE" || true)"; echo reached' ) );

ck( 'a grep that matches nothing ends the script at the assignment', array( $aborts['status'], trim( $aborts['out'] ) ), array( 1, '' ) );
ck( 'and does not once the assignment cannot fail', array( $reaches['status'], trim( $reaches['out'] ) ), array( 0, 'reached' ) );

$build_src = (string) file_get_contents( $root . '/bin/build' );

ck( 'the builder keeps every failure fatal', false !== strpos( $build_src, 'set -euo pipefail' ), true );
ck( 'the version line cannot abort the script in silence', 1 === preg_match( '/version="\$\(unzip[^\n]*\|\| true\)"/', $build_src ), true );
ck( 'and a version it cannot read is said out loud', false !== strpos( $build_src, 'ERROR: no Version line' ), true );
ck( 'the theme fallback that could never run is gone', false !== strpos( $build_src, 'style.css' ), false );

// The same shape twice more: the entry list was read by its own `unzip` in two separate
// command substitutions, one of them inside printf's own arguments, so an archive that could
// not be read back ended the build at that line with nothing said. One guarded read, reused.
$report_line = preg_match( '/printf \'built[^\n]*\n[^\n]*\n/', $build_src, $m ) ? $m[0] : '';

ck( 'the archive is read back once, and a read that fails is said out loud', array(
	1 === preg_match( '/entries="\$\(unzip -Z1 "\$out" \|\| true\)"/', $build_src ),
	false !== strpos( $build_src, 'ERROR: could not read' ),
	substr_count( $build_src, 'unzip -Z1' ),
), array( true, true, 1 ) );
ck( 'and the line that reports the build runs no command of its own', array( '' !== $report_line, false !== strpos( $report_line, '$(' ) ), array( true, false ) );

// A linked worktree under .worktrees/ is named after its branch, and a clone can be made under any
// name, while the zip's one folder has to be the plugin's slug, which WordPress installs it under. So
// a copy of the builder runs in a small plugin tree whose folder is another name, inside a
// .worktrees/ folder: the slug is read from the plugin's header, and the tree is zipped under it.
$elsewhere = $scratch . '/checkout/.worktrees/other-branch';

put( $elsewhere . '/bin/build', $build_src );
put( $elsewhere . '/.distignore', (string) file_get_contents( $root . '/.distignore' ) );
put( $elsewhere . '/wpcredits-program-manager.php', "<?php\n/**\n * Plugin Name:       WPCredits Program Manager\n * Version:           9.9.9\n * Text Domain:       wpcredits-program-manager\n */\n" );
put( $elsewhere . '/readme.txt', "=== WPCredits Program Manager ===\n" );
// Claude Code keeps a session's worktree, a whole second copy of the plugin, under .claude/worktrees/,
// git-ignored only through .git/info/exclude, and its settings beside it. On 6 December 2026 the build
// of this checkout zipped another session's worktree that sat there, and nothing of .claude/ ships.
put( $elsewhere . '/.claude/worktrees/some-session/wpcredits-program-manager.php', "<?php\n// Another session's copy of the plugin.\n" );
put( $elsewhere . '/.claude/settings.local.json', "{}\n" );
// The floorplan skill draws its map of the code into floorplan/ beside the code: one page of the whole
// codebase, with the paths of the machine it was drawn on, kept out of git by its own .gitignore. On
// 6 December 2026 a build of this checkout carried 106 of its files, and none of them ships.
put( $elsewhere . '/floorplan/index.html', "<!DOCTYPE html>\n<title>Floorplan</title>\n" );
put( $elsewhere . '/floorplan/descriptions/includes.md', "The includes folder.\n" );
// The improve skill writes its plans into plans/ at the root of the checkout, git-ignored only through
// .git/info/exclude. On 6 December 2026 a build of this checkout carried its README. Only that root
// folder stays out: a folder of the plugin's own named plans, deeper in the tree, still ships.
put( $elsewhere . '/plans/README.md', "# Improvement plans\n" );
put( $elsewhere . '/includes/plans/class-wpcpm-plan.php', "<?php\n// A folder of the plugin's own that happens to be named plans.\n" );

$renamed_zip = $scratch . '/renamed.zip';
$renamed     = run( 'bash ' . escapeshellarg( $elsewhere . '/bin/build' ) . ' ' . escapeshellarg( $renamed_zip ) . ' 2>&1' );
$renamed_in  = is_file( $renamed_zip ) ? run( 'unzip -Z1 ' . escapeshellarg( $renamed_zip ) ) : array( 'out' => '' );
$entries     = array_values( array_filter( explode( "\n", trim( $renamed_in['out'] ) ) ) );

sort( $entries );

ck( 'a tree in a folder of another name, a worktree\'s under .worktrees/ among them, builds under the slug its plugin header names, with its version, and nothing else of the tree around it',
	array(
		$renamed['status'],
		false !== strpos( $renamed['out'], 'top-level: wpcredits-program-manager ' ),
		false !== strpos( $renamed['out'], 'version inside: 9.9.9' ),
		$entries,
	),
	array(
		0,
		true,
		true,
		array(
			'wpcredits-program-manager/',
			'wpcredits-program-manager/includes/',
			'wpcredits-program-manager/includes/plans/',
			'wpcredits-program-manager/includes/plans/class-wpcpm-plan.php',
			'wpcredits-program-manager/readme.txt',
			'wpcredits-program-manager/wpcredits-program-manager.php',
		),
	) );
ck( 'and a .claude/ folder in the tree, with a session\'s worktree under it, stays out of the zip',
	array( '' !== trim( $renamed_in['out'] ), array_values( preg_grep( '#/\.claude(/|$)#', $entries ) ) ),
	array( true, array() ) );
ck( 'and so does a floorplan/ folder, the map of the code the floorplan skill draws beside it',
	array( '' !== trim( $renamed_in['out'] ), array_values( preg_grep( '#/floorplan(/|$)#', $entries ) ) ),
	array( true, array() ) );
ck( 'and so does the plans/ folder the improve skill writes at the root, while a folder of the plugin\'s own named plans still ships',
	array(
		'' !== trim( $renamed_in['out'] ),
		array_values( preg_grep( '#^wpcredits-program-manager/plans(/|$)#', $entries ) ),
		in_array( 'wpcredits-program-manager/includes/plans/class-wpcpm-plan.php', $entries, true ),
	),
	array( true, array(), true ) );

/* ---- bin/check-standards.sh ---------------------------------------------- */

echo "\n=== bin/check-standards.sh ===\n";

/**
 * A stand-in for phpcs that writes the summary report phpcs writes and exits the way it does.
 *
 * @param string $dir      Directory to put the executable in.
 * @param int    $errors   Errors to report.
 * @param int    $warnings Warnings to report.
 * @return string The directory, to put on PATH.
 */
function fake_phpcs( $dir, $errors, $warnings ) {
	$total = sprintf(
		'A TOTAL OF %d ERROR%s AND %d WARNING%s WERE FOUND IN 29 FILES',
		$errors,
		1 === $errors ? '' : 'S',
		$warnings,
		1 === $warnings ? '' : 'S'
	);

	put(
		$dir . '/phpcs',
		"#!/bin/sh\n"
		. "# Stand-in for phpcs (bin/test-tooling.php). Writes the summary, exits 2 when it\n"
		. "# reported anything at all, which is what phpcs does and what FSUIT-11 was about.\n"
		. "for arg in \"\$@\"; do\n"
		. "\tcase \"\$arg\" in --report-summary=*) printf '%s\\n' \"" . $total . "\" > \"\${arg#--report-summary=}\" ;; esac\n"
		. "done\n"
		. "echo 'FILE: somewhere.php'\n"
		. "test " . (int) ( $errors + $warnings ) . " -eq 0 && exit 0\n"
		. "exit 2\n"
	);

	chmod( $dir . '/phpcs', 0755 );

	return $dir;
}

/**
 * A stand-in for a phpcs that cannot run at all: no summary report, and the status phpcs
 * returns when it hits a processing error rather than a coding standard finding.
 *
 * @param string $dir Directory to put the executable in.
 * @return string The directory, to put on PATH.
 */
function broken_phpcs( $dir ) {
	put(
		$dir . '/phpcs',
		"#!/bin/sh\n"
		. "# Stand-in for a phpcs that cannot run (bin/test-tooling.php). It writes no summary\n"
		. "# report and exits 3, which is what phpcs does when it cannot load a standard.\n"
		. "echo 'ERROR: the \"WordPress\" coding standard is not installed.' >&2\n"
		. "exit 3\n"
	);

	chmod( $dir . '/phpcs', 0755 );

	return $dir;
}

$clean_dir = fake_phpcs( $scratch . '/clean', 0, 96 );
$dirty_dir = fake_phpcs( $scratch . '/dirty', 3, 5 );
$none_dir  = fake_phpcs( $scratch . '/none', 0, 0 );
$broke_dir = broken_phpcs( $scratch . '/broken' );

$clean = run( 'PATH=' . escapeshellarg( $clean_dir ) . ':$PATH bash bin/check-standards.sh' );
$dirty = run( 'PATH=' . escapeshellarg( $dirty_dir ) . ':$PATH bash bin/check-standards.sh' );
$none  = run( 'PATH=' . escapeshellarg( $none_dir ) . ':$PATH bash bin/check-standards.sh' );
$broke = run( 'PATH=' . escapeshellarg( $broke_dir ) . ':$PATH bash bin/check-standards.sh' );

ck( 'warnings alone are not a failure, whatever status phpcs itself returns', $clean['status'], 0 );
ck( 'and the count is printed for the record', false !== strpos( $clean['out'], '96 warnings' ), true );
ck( 'the report itself is still printed', false !== strpos( $clean['out'], 'FILE: somewhere.php' ), true );
ck( 'an error is a failure', $dirty['status'], 1 );
ck( 'and is named with its count', false !== strpos( $dirty['out'] . $dirty['err'], '3 errors' ), true );
ck( 'a tree with nothing to report passes too', array( $none['status'], false !== strpos( $none['out'], '0 warnings' ) ), array( 0, true ) );

// A gate that passes when its own checker is broken is a worse failure than the one being
// fixed: with no summary line the error count read 0 and the script announced a clean tree.
ck( 'a phpcs that cannot run is a failure, never a clean tree', $broke['status'], 1 );
ck( 'and it says so, naming the status phpcs returned', array(
	false !== strpos( $broke['out'] . $broke['err'], 'phpcs could not be run' ),
	false !== strpos( $broke['out'] . $broke['err'], 'exited 3' ),
	false !== strpos( $broke['out'], 'warnings, no errors' ),
), array( true, true, false ) );

/* ---- bin/check-spelling.php ---------------------------------------------- */

echo "\n=== bin/check-spelling.php ===\n";

ck( 'this tree is US English throughout', run( 'php bin/check-spelling.php' )['status'], 0 );

// A gate that goes green over nothing is not a gate: a mistyped path, and an argument meant
// as a flag, both read as a root holding no files at all and passed without reading a word.
$bad_root = run( 'php bin/check-spelling.php /no/such/tree' );
$stray    = run( 'php bin/check-spelling.php --fix' );

ck( 'a root that is not a plugin tree is refused', array( $bad_root['status'], $stray['status'] ), array( 1, 1 ) );
ck( 'and the message carries the path it was given, and claims nothing', array(
	false !== strpos( $bad_root['out'] . $bad_root['err'], '/no/such/tree' ),
	false !== strpos( $bad_root['out'], 'US English throughout' ),
), array( true, false ) );

// The finding: a block's title and description are what the inserter shows and what
// translators translate, and neither was read. Checked against a scratch tree, so the check
// can be caught being wrong without a British spelling being committed to prove it.
put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Form\",\n\t\"description\": \"The form a company fills in.\"\n}\n" );
put( $scratch . '/tree/readme.txt', "Nothing to see.\n" );

$ok_tree = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'a clean scratch tree passes', $ok_tree['status'], 0 );
ck( 'and says the blocks were read', false !== strpos( $ok_tree['out'], 'block' ), true );

put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Programme\",\n\t\"description\": \"The form a company fills in.\"\n}\n" );
$title = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'a British spelling in a block title is a failure', $title['status'], 1 );
ck( 'named with the file and the word', array(
	false !== strpos( $title['out'], 'blocks/probe/block.json' ),
	false !== strpos( $title['out'], 'Programme' ),
), array( true, true ) );

put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Form\",\n\t\"description\": \"Shows the colour of the offer.\"\n}\n" );
$description = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'and so is one in a description', array( $description['status'], false !== strpos( $description['out'], 'colour' ) ), array( 1, true ) );

// The final fix wave, item 13: the checker matches whole words and its list named "grey", so
// "greyed" passed, as did every -ed and -ing form of a stem the list did not spell out.
$inflected = array();

foreach ( array( 'greyed', 'greying', 'colouring', 'centred', 'catalogued', 'customising', 'summarising', 'authorising', 'prioritised', 'optimising', 'finalised', 'realising', 'practising', 'honoured', 'neighbouring', 'modelling', 'travelling' ) as $word ) {
	put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Form\",\n\t\"description\": \"The button is " . $word . " for now.\"\n}\n" );
	$inflected_run      = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );
	$inflected[ $word ] = array( $inflected_run['status'], false !== strpos( $inflected_run['out'], $word ) );
}

put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Form\",\n\t\"description\": \"Grayed, coloring, centered, cataloged, customizing, summarizing, authorizing, prioritized, optimizing, finalized, realizing, practicing, honored, neighboring, modeling, traveling, and two analyses.\"\n}\n" );
$us_forms = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'a British spelling ending in -ed or -ing is a failure too, named with the word, and the US spelling of each is not',
	array( $inflected, $us_forms['status'] ),
	array( array_fill_keys( array_keys( $inflected ), array( 1, true ) ), 0 ) );

// bin/ is published on the public GitHub mirror, so the prose that explains the fixtures is
// read there like any other text, and one of those files is committed data. Four British
// spellings reached a fixture's own comment before this pass existed.
put( $scratch . '/tree/blocks/probe/block.json', "{\n\t\"title\": \"Sponsor Application Form\",\n\t\"description\": \"The form a company fills in.\"\n}\n" );
put( $scratch . '/tree/bin/fixtures/probe.json', "{\n\t\"_comment\": \"Recorded for one organisation.\"\n}\n" );

$fixture_prose = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'a British spelling in a fixture comment is a failure', array( $fixture_prose['status'], false !== strpos( $fixture_prose['out'], 'organisation' ) ), array( 1, true ) );

unlink( $scratch . '/tree/bin/fixtures/probe.json' );
put( $scratch . '/tree/bin/anonymize-fixtures.php', "<?php\n/**\n * A script whose docblock names an organisation.\n */\n" );

$script_prose = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'and so is one in a script that makes or checks them', array( $script_prose['status'], false !== strpos( $script_prose['out'], 'anonymize-fixtures.php' ) ), array( 1, true ) );

// The seed definitions' why notes ship in the zip under includes/tracks/seeds/, and the Track
// Builder shows each to a program manager as a question's Developer note. A script writes them
// into committed data, the reason given above for reading the anonymizer, and no pass read them
// (the deep check of 1.109.1, TESTS-DOCS-7). Only the notes: a question's key is the base's own
// column name, which is left as the base spells it.
unlink( $scratch . '/tree/bin/anonymize-fixtures.php' );
put( $scratch . '/tree/includes/tracks/seeds/probe.json', "{\n\t\"questions\": {\n\t\t\"Favourite colour\": {\n\t\t\t\"label\": \"Favorite color\",\n\t\t\t\"why\": \"The column is the base's, spelled as the base spells it.\"\n\t\t}\n\t}\n}\n" );

$seed_key = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

put( $scratch . '/tree/includes/tracks/seeds/probe.json', "{\n\t\"questions\": {\n\t\t\"Hours\": {\n\t\t\t\"label\": \"Hours contributed\",\n\t\t\t\"why\": \"The colour of the chip is the base's.\"\n\t\t}\n\t}\n}\n" );

$seed_note = run( 'php bin/check-spelling.php ' . escapeshellarg( $scratch . '/tree' ) );

ck( 'a British spelling in a seed\'s why note is a failure, named with the seed and the word, and one in a column name the base spells is not', array(
	$seed_key['status'],
	$seed_note['status'],
	false !== strpos( $seed_note['out'], 'includes/tracks/seeds/probe.json' ),
	false !== strpos( $seed_note['out'], 'colour' ),
), array( 0, 1, true, true ) );

/* ---- The other branches' worktrees --------------------------------------- */

echo "\n=== The other branches' worktrees ===\n";

// The references check reads the tree it sits in, so a copy of it is run inside a scratch tree
// holding one sound class and, in a worktree, a class whose references resolve nowhere. The line
// it ends on is pinned whole: the one class read, and its one reference, show the check did not go
// green over nothing. The tree's own folder is named worktrees, without the dot, so a skip wider
// than the `.worktrees/` folder would skip the sound class too.
$tree = $scratch . '/worktrees';

put( $tree . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $tree . '/includes/class-wpcpm-probe.php', "<?php\nclass WPCPM_Probe {\n\tconst HERE = 1;\n\n\tpublic function here() {\n\t\treturn self::HERE;\n\t}\n}\n" );
put( $tree . '/.worktrees/other-branch/includes/class-wpcpm-elsewhere.php', "<?php\nclass WPCPM_Elsewhere {\n\tpublic function gone() {\n\t\treturn self::GONE + WPCPM_Probe::GONE;\n\t}\n}\n" );
// A Claude Code session keeps its worktree, another branch's copy of the plugin, under .claude/worktrees/.
put( $tree . '/.claude/worktrees/some-session/includes/class-wpcpm-session.php', "<?php\nclass WPCPM_Session {\n\tpublic function gone() {\n\t\treturn self::GONE + WPCPM_Probe::GONE;\n\t}\n}\n" );
// Nor is anything under floorplan/, the map of the code the floorplan skill draws, the plugin's code.
put( $tree . '/floorplan/class-wpcpm-drawn.php', "<?php\nclass WPCPM_Drawn {\n\tpublic function gone() {\n\t\treturn self::GONE + WPCPM_Probe::GONE;\n\t}\n}\n" );

$refs = run( 'php ' . escapeshellarg( $tree . '/bin/check-references.php' ) );

ck( 'the references check reads this checkout\'s own classes and none under .worktrees/, where the other branches\' worktrees sit, under .claude/, where a session\'s sits, or under floorplan/, the map of the code',
    array( $refs['status'], trim( $refs['out'] ) ),
    array( 0, '1 classes, 1 references checked, 0 form handlers scanned - all resolve' ) );

// And a worktree checks its own tree: run from a copy that is itself a worktree under .worktrees/, a
// skip matching the worktree's own path would read nothing at all and go green over nothing. Its
// .worktrees/ folder, were it to hold another branch's, is still left out.
$branch = $scratch . '/checkout/.worktrees/one-branch';

put( $branch . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $branch . '/includes/class-wpcpm-probe.php', "<?php\nclass WPCPM_Probe {\n\tconst HERE = 1;\n\n\tpublic function here() {\n\t\treturn self::HERE;\n\t}\n}\n" );
put( $branch . '/includes/class-wpcpm-probe-gone.php', "<?php\nclass WPCPM_Probe_Gone {\n\tpublic function gone() {\n\t\treturn self::GONE;\n\t}\n}\n" );
put( $branch . '/.worktrees/other-branch/includes/class-wpcpm-elsewhere.php', "<?php\nclass WPCPM_Elsewhere {\n\tpublic function gone() {\n\t\treturn self::GONE + WPCPM_Probe::GONE;\n\t}\n}\n" );

$in_branch = run( 'php ' . escapeshellarg( $branch . '/bin/check-references.php' ) );

ck( 'run from a worktree under .worktrees/, the references check reads that worktree\'s own classes, finding the one reference that resolves nowhere, and still none of a worktree inside it',
    array( $in_branch['status'], substr_count( $in_branch['out'], 'UNDEFINED' ), false !== strpos( $in_branch['out'], 'UNDEFINED  WPCPM_Probe_Gone::GONE' ), trim( (string) substr( rtrim( $in_branch['out'] ), (int) strrpos( rtrim( $in_branch['out'] ), "\n" ) ) ) ),
    array( 1, 1, true, '2 classes, 2 references checked, 0 form handlers scanned - 1 PROBLEM(S)' ) );

// phpcs is not run here (the header says why), so its ruleset is read the way phpcs reads it: as
// elements, so a pattern left in a comment counts for nothing, each applied the way phpcs 3's file
// filter applies one (`PHP_CodeSniffer\Filters\Filter::shouldIgnorePath()`): a pattern ending in
// `/*` leaves out a folder and all in it, `*` is any run of characters, the match ignores case, and
// a pattern of type `relative` is matched against the path from the tree phpcs checks, the ruleset's
// own `<file>.</file>`, rather than against the whole path. The dead annotations check runs phpcs
// through the same ruleset.
$ruleset  = new DOMDocument();
$loaded   = $ruleset->load( $root . '/phpcs.xml.dist' );
$patterns = array();

foreach ( $ruleset->getElementsByTagName( 'exclude-pattern' ) as $pattern ) {
	$patterns[ trim( $pattern->textContent ) ] = 'relative' === $pattern->getAttribute( 'type' ) ? 'relative' : 'absolute';
}

/**
 * Whether the ruleset's patterns leave a path out of a phpcs run over a tree, as phpcs 3 decides it.
 *
 * @param array<string, string> $patterns Pattern => `relative` or `absolute`.
 * @param string                $tree     The tree phpcs checks.
 * @param string                $path     A path inside it.
 * @param bool                  $is_dir   Whether the path is a folder.
 * @return bool
 */
function wpcpm_phpcs_leaves_out( array $patterns, $tree, $path, $is_dir ) {
	$relative = 0 === strpos( $path, $tree ) ? substr( $path, strlen( $tree ) + 1 ) : $path;

	foreach ( $patterns as $pattern => $type ) {
		if ( '/*' === substr( $pattern, -2 ) && $is_dir ) {
			$pattern = substr( $pattern, 0, -2 ) . '(?=/|$)';
		} elseif ( $is_dir ) {
			continue;
		}

		if ( 1 === preg_match( '`' . strtr( $pattern, array( '\\,' => ',', '*' => '.*' ) ) . '`i', 'relative' === $type ? $relative : $path ) ) {
			return true;
		}
	}

	return false;
}

$checkout   = '/sites/wpcredits-program-manager';
$worktree   = $checkout . '/.worktrees/one-branch';
$session    = $checkout . '/.claude/worktrees/some-session';
$left_out   = function ( $tree, $inside, $is_dir = false ) use ( $patterns ) {
	return wpcpm_phpcs_leaves_out( $patterns, $tree, $tree . '/' . $inside, $is_dir );
};

ck( 'the standards, and the dead annotations check through them, leave out a .worktrees/ folder in the tree they check as they leave out .superpowers/ and bin/, and check every file of a tree that is itself a worktree under .worktrees/',
    array(
		$loaded,
		$left_out( $checkout, 'includes/class-wpcpm-probe.php' ),
		$left_out( $checkout, '.worktrees', true ),
		$left_out( $checkout, '.worktrees/one-branch/includes/class-wpcpm-probe.php' ),
		$left_out( $checkout, '.superpowers/scratch.php' ),
		$left_out( $checkout, 'bin/test-tooling.php' ),
		$left_out( $worktree, 'includes/class-wpcpm-probe.php' ),
		$left_out( $worktree, 'includes', true ),
		$left_out( $worktree, 'wpcredits-program-manager.php' ),
		$left_out( $worktree, '.worktrees/other-branch/includes/class-wpcpm-elsewhere.php' ),
		$left_out( $worktree, 'bin/test-tooling.php' ),
	),
    array( true, false, true, true, true, true, false, false, false, true, true ) );
ck( 'and leave out .claude/, where a Claude Code session keeps its worktree, and check every file of a tree that is itself a session\'s worktree under .claude/worktrees/',
    array(
		$left_out( $checkout, '.claude', true ),
		$left_out( $checkout, '.claude/worktrees/some-session/includes/class-wpcpm-probe.php' ),
		$left_out( $checkout, '.claude/settings.local.json' ),
		$left_out( $session, 'includes/class-wpcpm-probe.php' ),
		$left_out( $session, 'includes', true ),
		$left_out( $session, 'wpcredits-program-manager.php' ),
	),
    array( true, true, true, false, false, false ) );
ck( 'and leave out floorplan/, the map of the code the floorplan skill draws, while a file or folder of that name inside the plugin is still checked',
    array(
		$left_out( $checkout, 'floorplan', true ),
		$left_out( $checkout, 'floorplan/drawn.php' ),
		$left_out( $checkout, 'includes/floorplan', true ),
		$left_out( $checkout, 'includes/floorplan.php' ),
	),
    array( true, true, false, false ) );

// The dash scan in bin/check-standards.sh is grep over the tree it is run from, so it is run from a
// scratch plugin tree whose one dash is in a worktree, with the stand-in phpcs reporting nothing.
// The dash is written as its bytes, because this file is scanned by the same rule.
put( $scratch . '/dashes/phpcs.xml.dist', "<?xml version=\"1.0\"?>\n<ruleset name=\"Probe\"/>\n" );
put( $scratch . '/dashes/readme.txt', "Nothing to see.\n" );
put( $scratch . '/dashes/bin/check-spelling.php', (string) file_get_contents( $root . '/bin/check-spelling.php' ) );
put( $scratch . '/dashes/.worktrees/other-branch/includes/probe.php', "<?php\n// The other branch's text, its dash and all: \xe2\x80\x94\n" );
put( $scratch . '/dashes/.claude/worktrees/some-session/includes/probe.php', "<?php\n// A session's copy, its dash and all: \xe2\x80\x94\n" );
put( $scratch . '/dashes/floorplan/descriptions/includes.md', "The map's own words, its dash and all: \xe2\x80\x94\n" );

$dashes = run( 'cd ' . escapeshellarg( $scratch . '/dashes' ) . ' && PATH=' . escapeshellarg( $none_dir ) . ':$PATH bash ' . escapeshellarg( $root . '/bin/check-standards.sh' ) );

ck( 'and so does the standards\' dash scan: a dash in another branch\'s worktree, under .worktrees/ or a session\'s under .claude/, is that branch\'s to check, and one in floorplan/ is the map\'s',
    array( $dashes['status'], false !== strpos( $dashes['out'] . $dashes['err'], 'Em or en dashes found' ), false !== strpos( $dashes['out'], '0 warnings, no errors.' ) ),
    array( 0, false, true ) );

// And a dash the scan does own is reported, with its file and line, and fails the check. What it found
// is held in the script, not in a file: a fixed path under /tmp was written and removed by every run at
// once, a run in another worktree among them.
put( $scratch . '/dashes-found/phpcs.xml.dist', "<?xml version=\"1.0\"?>\n<ruleset name=\"Probe\"/>\n" );
put( $scratch . '/dashes-found/includes/probe.php', "<?php\n// This tree's own text, its dash and all: \xe2\x80\x94\n" );

$found     = run( 'cd ' . escapeshellarg( $scratch . '/dashes-found' ) . ' && PATH=' . escapeshellarg( $none_dir ) . ':$PATH bash ' . escapeshellarg( $root . '/bin/check-standards.sh' ) );
$standards = (string) file_get_contents( $root . '/bin/check-standards.sh' );

ck( 'a dash in the tree\'s own files is reported with its file and line, and fails the check',
    array( $found['status'], false !== strpos( $found['err'], 'Em or en dashes found' ), false !== strpos( $found['err'], './includes/probe.php:2:' ) ),
    array( 1, true, true ) );
ck( 'and the scan keeps what it found to itself, in no file under /tmp that a run in another tree writes and removes at the same time',
    preg_match_all( '#/tmp/#', $standards ),
    0 );

/* ---- Traits --------------------------------------------------------------- */

echo "\n=== The references check and traits ===\n";

// A copy of the check runs over a scratch tree: a trait whose two methods each read a constant; a
// class holding both, which calls one of the trait's methods through `self::`; a class holding one,
// which replaces the method that reads the other; and a class holding one, which does not.
$traited = $scratch . '/traits';

put( $traited . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $traited . '/includes/trait-wpcpm-probe-screen.php', "<?php\ntrait WPCPM_Probe_Screen {\n\tpublic function tab() {\n\t\treturn static::TAB;\n\t}\n\n\tpublic function title() {\n\t\treturn static::TITLE;\n\t}\n}\n" );
put( $traited . '/includes/class-wpcpm-probe-full.php', "<?php\nclass WPCPM_Probe_Full {\n\tuse WPCPM_Probe_Screen;\n\n\tconst TAB   = 'full';\n\tconst TITLE = 'Full';\n\n\tpublic function here() {\n\t\treturn self::tab();\n\t}\n}\n" );
put( $traited . '/includes/class-wpcpm-probe-own.php', "<?php\nclass WPCPM_Probe_Own {\n\tuse WPCPM_Probe_Screen;\n\n\tconst TAB = 'own';\n\n\tpublic function title() {\n\t\treturn 'Own';\n\t}\n}\n" );
put( $traited . '/includes/class-wpcpm-probe-short.php', "<?php\nclass WPCPM_Probe_Short {\n\tuse WPCPM_Probe_Screen;\n\n\tconst TAB = 'short';\n}\n" );

$traits = run( 'php ' . escapeshellarg( $traited . '/bin/check-references.php' ) );
$summed = trim( (string) substr( rtrim( $traits['out'] ), (int) strrpos( rtrim( $traits['out'] ), "\n" ) ) );

ck( 'the references check reads a trait\'s methods as those of each class that uses it, and finds the one constant the trait reads that a class using it lacks, but not in a method a class replaces',
    array( $traits['status'], substr_count( $traits['out'], 'UNDEFINED' ), false !== strpos( $traits['out'], 'UNDEFINED  WPCPM_Probe_Short::TITLE' ), $summed ),
    array( 1, 1, true, '3 classes, 6 references checked, 0 form handlers scanned - 1 PROBLEM(S)' ) );

// A class can take two traits in one `use`, and adapt them in a block after it. Each trait named is
// read, so a class holding both finds the methods of both and has the references of both checked; a
// trait nobody declares is named as one.
$paired = $scratch . '/traits-paired';

put( $paired . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $paired . '/includes/trait-wpcpm-probe-tabs.php', "<?php\ntrait WPCPM_Probe_Tabs {\n\tpublic function tab() {\n\t\treturn static::TAB;\n\t}\n}\n" );
put( $paired . '/includes/trait-wpcpm-probe-titles.php', "<?php\ntrait WPCPM_Probe_Titles {\n\tpublic function title() {\n\t\treturn static::TITLE;\n\t}\n}\n" );
put( $paired . '/includes/class-wpcpm-probe-both.php', "<?php\nclass WPCPM_Probe_Both {\n\tuse WPCPM_Probe_Tabs, WPCPM_Probe_Titles;\n\n\tconst TAB = 'both';\n\n\tpublic function here() {\n\t\treturn self::tab() . self::title();\n\t}\n}\n" );
put( $paired . '/includes/class-wpcpm-probe-adapted.php', "<?php\nclass WPCPM_Probe_Adapted {\n\tuse WPCPM_Probe_Tabs, WPCPM_Probe_Titles {\n\t\ttitle as protected;\n\t}\n\n\tconst TAB   = 'adapted';\n\tconst TITLE = 'Adapted';\n\n\tpublic function here() {\n\t\treturn self::tab() . self::title();\n\t}\n}\n" );
put( $paired . '/includes/class-wpcpm-probe-lost.php', "<?php\nclass WPCPM_Probe_Lost {\n\tuse WPCPM_Probe_Nowhere;\n}\n" );

$pairs      = run( 'php ' . escapeshellarg( $paired . '/bin/check-references.php' ) );
$pairs_line = trim( (string) substr( rtrim( $pairs['out'] ), (int) strrpos( rtrim( $pairs['out'] ), "\n" ) ) );

ck( 'and reads both traits of a `use` naming two, with or without a block adapting them, finding the constant one of them reads that a class lacks, and names a trait nobody declares',
    array(
		$pairs['status'],
		substr_count( $pairs['out'], 'UNDEFINED' ),
		false !== strpos( $pairs['out'], 'UNDEFINED  WPCPM_Probe_Both::TITLE' ),
		false !== strpos( $pairs['out'], 'UNKNOWN TRAIT  WPCPM_Probe_Nowhere, used by WPCPM_Probe_Lost' ),
		$pairs_line,
	),
    array( 1, 1, true, true, '3 classes, 8 references checked, 0 form handlers scanned - 2 PROBLEM(S)' ) );

// A class that declares a method of the trait's name replaces the trait's, and the references in the
// trait's body are not its to answer for; one that keeps the trait's method under another name with
// `as` still runs that body under the other name, so they are its own again, and the other name is
// one of its methods. The scratch tree holds a trait whose one method reads a constant nobody
// declares, a class that replaces the method, and a class that replaces it too but keeps the trait's
// under another name and calls it by that name.
$kept = $scratch . '/traits-kept';

put( $kept . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $kept . '/includes/trait-wpcpm-probe-shared.php', "<?php\ntrait WPCPM_Probe_Shared {\n\tpublic static function load() {\n\t\treturn static::MISSING;\n\t}\n}\n" );
put( $kept . '/includes/class-wpcpm-probe-replaced.php', "<?php\nclass WPCPM_Probe_Replaced {\n\tuse WPCPM_Probe_Shared;\n\n\tpublic static function load() {\n\t\treturn 1;\n\t}\n}\n" );
put( $kept . '/includes/class-wpcpm-probe-kept.php', "<?php\nclass WPCPM_Probe_Kept {\n\tuse WPCPM_Probe_Shared {\n\t\tload as private load_shared;\n\t}\n\n\tpublic static function load() {\n\t\treturn self::load_shared();\n\t}\n}\n" );

$kept_run = run( 'php ' . escapeshellarg( $kept . '/bin/check-references.php' ) );

ck( 'a class keeping a trait\'s method under another name answers for the references in its body, which a class replacing the method does not, and calls it by the other name without a report',
    array(
		$kept_run['status'],
		substr_count( $kept_run['out'], 'UNDEFINED' ),
		false !== strpos( $kept_run['out'], 'UNDEFINED  WPCPM_Probe_Kept::MISSING' ),
		false !== strpos( $kept_run['out'], 'WPCPM_Probe_Replaced::MISSING' ),
		false !== strpos( $kept_run['out'], 'load_shared' ),
	),
    array( 1, 1, true, false, false ) );

// The other spellings of the rule. One that only changes the method's visibility (`load as
// protected;`) gives it no other name, so the class's own method still replaces the trait's. One
// that names the trait (`WPCPM_Probe_Shared::load as load_shared;`) keeps that trait's method, as
// the unqualified form does. And it keeps that trait's alone: a class using a second trait with a
// method of the same name, which the class's own replaces, answers for the first trait's body and
// not for the second's.
$spelled = $scratch . '/traits-spelled';

put( $spelled . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $spelled . '/includes/trait-wpcpm-probe-shared.php', "<?php\ntrait WPCPM_Probe_Shared {\n\tpublic static function load() {\n\t\treturn static::MISSING;\n\t}\n}\n" );
put( $spelled . '/includes/trait-wpcpm-probe-other.php', "<?php\ntrait WPCPM_Probe_Other {\n\tpublic static function load() {\n\t\treturn static::OTHER_MISSING;\n\t}\n}\n" );
put( $spelled . '/includes/class-wpcpm-probe-visible.php', "<?php\nclass WPCPM_Probe_Visible {\n\tuse WPCPM_Probe_Shared {\n\t\tload as protected;\n\t}\n\n\tpublic static function load() {\n\t\treturn 1;\n\t}\n}\n" );
put( $spelled . '/includes/class-wpcpm-probe-qualified.php', "<?php\nclass WPCPM_Probe_Qualified {\n\tuse WPCPM_Probe_Shared {\n\t\tWPCPM_Probe_Shared::load as load_shared;\n\t}\n\n\tpublic static function load() {\n\t\treturn self::load_shared();\n\t}\n}\n" );
put( $spelled . '/includes/class-wpcpm-probe-two.php', "<?php\nclass WPCPM_Probe_Two {\n\tuse WPCPM_Probe_Shared, WPCPM_Probe_Other {\n\t\tWPCPM_Probe_Shared::load as load_shared;\n\t}\n\n\tpublic static function load() {\n\t\treturn self::load_shared();\n\t}\n}\n" );

$spelled_run = run( 'php ' . escapeshellarg( $spelled . '/bin/check-references.php' ) );

ck( 'a rule changing only the visibility still lets the class\'s method replace the trait\'s; one naming the trait keeps that trait\'s method under the other name, and that trait\'s alone',
    array(
		$spelled_run['status'],
		substr_count( $spelled_run['out'], 'UNDEFINED' ),
		false !== strpos( $spelled_run['out'], 'WPCPM_Probe_Visible::' ),
		false !== strpos( $spelled_run['out'], 'UNDEFINED  WPCPM_Probe_Qualified::MISSING' ),
		false !== strpos( $spelled_run['out'], 'UNDEFINED  WPCPM_Probe_Two::MISSING' ),
		false !== strpos( $spelled_run['out'], 'OTHER_MISSING' ),
		false !== strpos( $spelled_run['out'], 'load_shared' ),
	),
    array( 1, 2, false, true, true, false, false ) );

/* ---- Constants with a visibility ------------------------------------------ */

echo "\n=== The references check and constants with a visibility ===\n";

// A class may declare a constant private (or protected, or public by keyword), and reads it through
// `self::`; the check counts each as the class's own, and still finds one nobody declares.
$visible = $scratch . '/consts-visible';

put( $visible . '/bin/check-references.php', (string) file_get_contents( $root . '/bin/check-references.php' ) );
put( $visible . '/includes/class-wpcpm-probe-private.php', "<?php\nclass WPCPM_Probe_Private {\n\tprivate const MOVES = array();\n\tprotected const KEPT = 1;\n\tpublic const SHOWN = 2;\n\n\tpublic static function here() {\n\t\treturn array( self::MOVES, self::KEPT, self::SHOWN, self::GONE );\n\t}\n}\n" );

$visible_run  = run( 'php ' . escapeshellarg( $visible . '/bin/check-references.php' ) );
$visible_line = trim( (string) substr( rtrim( $visible_run['out'] ), (int) strrpos( rtrim( $visible_run['out'] ), "\n" ) ) );

ck( 'the references check reads a private, a protected and a keyword-public constant as the class\'s own, read through self::, and still finds the one nobody declares',
    array(
		$visible_run['status'],
		substr_count( $visible_run['out'], 'UNDEFINED' ),
		false !== strpos( $visible_run['out'], 'UNDEFINED  WPCPM_Probe_Private::GONE' ),
		$visible_line,
	),
    array( 1, 1, true, '1 classes, 4 references checked, 0 form handlers scanned - 1 PROBLEM(S)' ) );

/* ---- bin/make-pot.sh and the translation template ------------------------ */

echo "\n=== bin/make-pot.sh and the translation template ===\n";

// The suites and their stand-ins call the translation functions with the plugin's text domain, so
// a template read from bin/ carries their strings: in release 1.121.0 a suite's stand-in gave the
// No account view's entry its plural. The script reads the tree by one list of folders it skips, the
// ones the zip leaves out and the hidden ones, on both of its paths, WP-CLI's and gettext's; and the
// template it wrote names no file under bin/, docs/ or a hidden folder.
$make_pot = (string) file_get_contents( $root . '/bin/make-pot.sh' );
$skip     = preg_match( '/^SKIP="([^"]*)"$/m', $make_pot, $skip_line ) ? preg_split( '/\s+/', trim( $skip_line[1] ) ) : array();
$template = (string) file_get_contents( $root . '/languages/wpcredits-program-manager.pot' );

preg_match_all( '/^#: (.+)$/m', $template, $reference_lines );

$read_from = array();
foreach ( $reference_lines[1] as $line ) {
	foreach ( preg_split( '/\s+/', trim( $line ) ) as $reference ) {
		$read_from[] = preg_replace( '/:\d+$/', '', $reference );
	}
}

ck( 'both of the script\'s paths skip one list, which holds bin/, docs/, the hidden folders that hold copies of the plugin, and floorplan/, the map of the code',
	array(
		array_values( array_intersect( array( 'bin', 'docs', '.superpowers', '.worktrees', '.claude', 'floorplan' ), $skip ) ),
		1 === preg_match( '/wp i18n make-pot [^\n]*--exclude="\$\( echo \$SKIP \| tr \' \' \',\' \)"/', $make_pot ),
		1 === preg_match( '/for dir in \$SKIP; do\s+PRUNE="\$PRUNE -not -path \.\/\$dir\/\*"/', $make_pot ),
		1 === preg_match( '/find \. -name \'\*\.php\' \$PRUNE/', $make_pot ),
	),
	array( array( 'bin', 'docs', '.superpowers', '.worktrees', '.claude', 'floorplan' ), true, true, true ) );
// The gettext path's lists and part templates went to five fixed paths under /tmp, the same five for
// every run at once, a run in another worktree among them. Each run now has a folder of its own.
ck( 'the gettext path works in a folder of its own, made with mktemp and removed when the script ends, and names no file under /tmp that two runs at once would share',
	array(
		preg_match_all( '#/tmp/#', $make_pot ),
		1 === preg_match( '/^WORK="\$\(mktemp -d "\$\{TMPDIR:-\/tmp\}\/wpcpm-make-pot\.XXXXXX"\)"$/m', $make_pot ),
		1 === preg_match( '/^trap \'rm -rf "\$WORK"\' EXIT$/m', $make_pot ),
	),
	array( 0, true, true ) );
ck( 'the template names no file under bin/, docs/, floorplan/ or a hidden folder, and is read from the plugin\'s own files',
	array(
		array_values( array_unique( array_filter( $read_from, function ( $path ) { return 1 === preg_match( '#^(bin/|docs/|floorplan/|\.)#', $path ); } ) ) ),
		count( $read_from ) > 1000,
		in_array( 'wpcredits-program-manager.php', $read_from, true ),
	),
	array( array(), true, true ) );

/* ---- The suites on PHP 7.4 ----------------------------------------------- */

echo "\n=== The suites on PHP 7.4 ===\n";

/**
 * The private and protected members a plugin tree's suites reach through reflection without making
 * them accessible first, as "suite: Class::member".
 *
 * Read from the source: each `$name = new ReflectionMethod( 'Class', 'member' )`, or
 * `ReflectionProperty`, with the names written out; the member's visibility where the plugin
 * declares it, in the class's own file or, for a member the class takes from a trait, in the file
 * of a trait the class uses; and whether the suite invokes it, reads it or writes it through
 * `$name`, and calls `$name->setAccessible( true )`. A class the plugin does not declare is a
 * suite's own stand-in, and a public member needs no step.
 *
 * @param string $plugin The plugin tree's root.
 * @return string[]
 */
function wpcpm_reflection_reaches( $plugin ) {
	$declared = array();
	$traits   = array();
	$uses     = array();
	$files    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin . '/includes', FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		if ( '.php' !== substr( (string) $file, -4 ) ) {
			continue;
		}

		$source = (string) file_get_contents( (string) $file );

		if ( preg_match_all( '/^trait (\w+)/m', $source, $found ) ) {
			foreach ( $found[1] as $trait ) {
				$traits[ $trait ] = (string) $file;
			}
		}

		if ( preg_match_all( '/^(?:abstract |final )?class (\w+)/m', $source, $classes ) ) {
			// The traits each `use` line names, in any of its forms (bin/check-references.php reads them so).
			preg_match_all( '/^\tuse ([^;{]+)[;{]/m', $source, $used );

			foreach ( $classes[1] as $class ) {
				$declared[ $class ] = (string) $file;
				$uses[ $class ]     = array_filter( array_map( 'trim', explode( ',', implode( ',', $used[1] ) ) ) );
			}
		}
	}

	$problems = array();

	foreach ( glob( $plugin . '/bin/test-*.php' ) as $suite ) {
		$source = (string) file_get_contents( $suite );

		preg_match_all( '/\$(\w+)\s*=\s*\(?\s*new Reflection(Method|Property)\(\s*\'(\w+)\'\s*,\s*\'(\w+)\'\s*\)/', $source, $reaches, PREG_SET_ORDER );

		foreach ( $reaches as $reach ) {
			list( , $variable, $kind, $class, $member ) = $reach;

			if ( ! isset( $declared[ $class ] ) ) {
				continue;
			}

			$declaration = 'Method' === $kind
				? '/^\s*((?:(?:public|protected|private|static|abstract|final)\s+)*)function\s+' . $member . '\s*\(/m'
				: '/^\s*((?:(?:public|protected|private|static|var)\s+)*)\$' . $member . '\b/m';

			// The class's own file first, then the files of the traits it uses: a member the class
			// declares itself replaces a trait's.
			$holders = array( $declared[ $class ] );

			foreach ( $uses[ $class ] as $trait ) {
				if ( isset( $traits[ $trait ] ) ) {
					$holders[] = $traits[ $trait ];
				}
			}

			$visibility = null;

			foreach ( $holders as $holder ) {
				if ( preg_match( $declaration, (string) file_get_contents( $holder ), $found ) ) {
					$visibility = $found[1];
					break;
				}
			}

			if ( null === $visibility || ! preg_match( '/\b(private|protected)\b/', $visibility ) ) {
				continue;
			}

			$used       = preg_match( '/\$' . $variable . '->(invoke|invokeArgs|getValue|setValue)\(/', $source );
			$accessible = preg_match( '/\$' . $variable . '->setAccessible\(\s*true\s*\)/', $source );

			if ( $used && ! $accessible ) {
				$problems[] = basename( $suite ) . ': ' . $class . '::' . $member;
			}
		}
	}

	sort( $problems );

	return $problems;
}

// A scratch tree first, so the reading is seen to find what it is for: one class with a private
// method and a public one, and three suites reaching them.
$reflected = $scratch . '/reflection';
$reach     = "<?php\n\$m = new ReflectionMethod( 'WPCPM_Probe', '%s' );\n%s\$m->invoke( new WPCPM_Probe() );\n";
$guard     = "if ( PHP_VERSION_ID < 80100 ) {\n\t\$m->setAccessible( true );\n}\n";

put( $reflected . '/includes/class-wpcpm-probe.php', "<?php\nclass WPCPM_Probe {\n\tprivate function hidden() {\n\t\treturn 1;\n\t}\n\n\tpublic function shown() {\n\t\treturn 2;\n\t}\n}\n" );
put( $reflected . '/bin/test-bare.php', sprintf( $reach, 'hidden', '' ) );
put( $reflected . '/bin/test-guarded.php', sprintf( $reach, 'hidden', $guard ) );
put( $reflected . '/bin/test-public.php', sprintf( $reach, 'shown', '' ) );

ck( 'a suite invoking a private method through reflection without making it accessible is found, one that makes it accessible is not, and a public method needs nothing',
    wpcpm_reflection_reaches( $reflected ),
    array( 'test-bare.php: WPCPM_Probe::hidden' ) );

// The screens' plumbing is a trait, so a module's private methods are declared in the trait's file,
// not the module's: the member is looked for in the traits a class uses when its own file does not
// declare it.
$traited_suites = $scratch . '/reflection-traits';

put( $traited_suites . '/includes/trait-wpcpm-probe-plumbing.php', "<?php\ntrait WPCPM_Probe_Plumbing {\n\tprivate function kept() {\n\t\treturn 1;\n\t}\n}\n" );
put( $traited_suites . '/includes/class-wpcpm-probe-module.php', "<?php\nclass WPCPM_Probe_Module {\n\tuse WPCPM_Probe_Plumbing;\n}\n" );
put( $traited_suites . '/bin/test-bare.php', "<?php\n\$m = new ReflectionMethod( 'WPCPM_Probe_Module', 'kept' );\n\$m->invoke( new WPCPM_Probe_Module() );\n" );
put( $traited_suites . '/bin/test-guarded.php', "<?php\n\$m = new ReflectionMethod( 'WPCPM_Probe_Module', 'kept' );\n" . $guard . "\$m->invoke( new WPCPM_Probe_Module() );\n" );

ck( 'a private method a class takes from a trait, reached through the class without making it accessible, is found as well, and one made accessible is not',
    wpcpm_reflection_reaches( $traited_suites ),
    array( 'test-bare.php: WPCPM_Probe_Module::kept' ) );
ck( 'and no suite here reaches a private or protected member that way, so each can run on PHP 7.4',
    wpcpm_reflection_reaches( $root ),
    array() );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
