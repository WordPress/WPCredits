<?php
/**
 * The connector is the only source.
 *
 * Nothing writes to the Airtable base any more: the plugin that used to has
 * been stripped and renamed. An option that still offers it offers a source
 * that can only go stale, silently, while the screen reports a figure.
 *
 * Checked by reading the source rather than by loading the classes: this suite
 * declares its own WPCCT_Sync stand-in, so the real one cannot be loaded beside
 * it.
 *
 * Required by run-tests.php.
 *
 * @package WPCC_Tracker
 */

$wpcct_src = array();

$wpcct_paths = array_merge(
	glob( __DIR__ . '/../includes/*.php' ),
	glob( __DIR__ . '/../*.php' ),
	glob( __DIR__ . '/../blocks/*/block.json' ),
	glob( __DIR__ . '/../blocks/*/*.php' )
);

foreach ( $wpcct_paths as $wpcct_path ) {
	$wpcct_src[ basename( dirname( $wpcct_path ) ) . '/' . basename( $wpcct_path ) ] = (string) file_get_contents( $wpcct_path );
	$wpcct_src[ basename( $wpcct_path ) ]                                           = (string) file_get_contents( $wpcct_path );
}

$wpcct_all = implode( "\n", $wpcct_src );

t_ok(
	false === strpos( $wpcct_all, 'SOURCE_AIRTABLE' ),
	'the Airtable source is gone from every file'
);

t_ok(
	false !== strpos(
		wpcct_method_body( $wpcct_src['class-wpcct-sync.php'], 'run' ),
		'self::read_from_connector()'
	),
	'and a sync reads the snapshot on this site -- the call is inside run(), not merely declared'
);

/* Assembled from pieces: a search-and-replace over the rename would otherwise
   rewrite the needle here and the check would pass while saying nothing. */
$wpcct_old_slug  = 'wordcamp' . '-airtable-' . 'connector';
$wpcct_old_title = 'WordCamp' . ' Airtable ' . 'Connector';

t_ok(
	false === strpos( $wpcct_all, $wpcct_old_slug ),
	'no file names the old connector slug'
);

t_ok(
	false === strpos( $wpcct_all, $wpcct_old_title ),
	'nor its old title'
);

/* Airtable identifiers were written into the code. With nothing reading that
   base they are a standing invitation to point this plugin back at stale data.
   Checked by their shape, not as a list of the three literals that happened to
   be here: a list cannot catch a fourth, and one of the three was never in this
   plugin at any commit. */
t_ok(
	! (bool) preg_match( '/\b(app|tbl|viw|fld|rec)[A-Za-z0-9]{14}\b/', $wpcct_all, $wpcct_hit ),
	'no Airtable identifier of any kind is hard-coded'
	. ( empty( $wpcct_hit ) ? '' : ' (found ' . $wpcct_hit[0] . ')' )
);

/* What has to keep working: the snapshot contract with the feed plugin. */
t_ok(
	false !== strpos( $wpcct_all, 'wcac_campus_snapshot_updated' ),
	'the snapshot-updated hook name is unchanged, so the dashboard still rebuilds'
);

/* An install upgraded from the two-hop era has 'airtable' stored as its source.
   Nothing may read that stored value any more: the guard on the snapshot hook
   compared it against the connector and returned early, so such an install
   would have stopped rebuilding the moment its only other source went away. */
t_ok(
	false === strpos( $wpcct_all, "settings['source']" ),
	'no code reads a stored source, so a legacy value cannot stop a rebuild'
);

t_ok(
	! (bool) preg_match( "/'source' *=> *self::SOURCE_/", $wpcct_src['class-wpcct-sync.php'] ),
	'and no source is stored in the settings at all'
);

/* With no source to choose and no token to hold, this plugin stores no settings
   at all. The registration has to go with the fields: a sanitise callback that
   returns an empty array because it has nothing left to sanitise would wipe the
   stored option the first time anyone pressed Save. */
t_ok(
	false === strpos( $wpcct_all, 'register_setting(' ),
	'no settings are registered, so Save cannot wipe a stored option'
);

t_ok(
	false === strpos( $wpcct_all, 'function sanitize(' ),
	'and the sanitise callback is gone with them'
);

t_ok(
	false === strpos( $wpcct_all, 'function settings()' ),
	'and nothing reads a settings array'
);

/* The two strings an administrator actually reads: the row on the Plugins screen
   and the card in the block inserter. Both said the figures are synced daily
   from Airtable, which would send someone hunting for a token this release
   removed. Checked apart from the slug and title needles above, because neither
   of those appears in "Synced daily from Airtable". */
t_ok(
	false === stripos( $wpcct_src['wpcc-tracker.php'], 'Airtable' ),
	'the plugin header does not tell administrators the data comes from Airtable'
);

foreach ( glob( __DIR__ . '/../blocks/*/block.json' ) as $wpcct_block ) {
	t_ok(
		false === stripos( (string) file_get_contents( $wpcct_block ), 'airtable' ),
		sprintf( 'nor does %s in the block inserter', basename( dirname( $wpcct_block ) ) )
	);
}

/* An install upgraded in place keeps wpcct_settings, and with it any Airtable
   token ever saved through the old form: autoloaded on every request, with no
   screen left to show it and no code left to read it. Deactivation does not run
   on an in-place upgrade, so the cleanup cannot live in deactivate(). */
t_ok(
	(bool) preg_match( '/delete_option\(\s*self::OPT_SETTINGS/', $wpcct_src['class-wpcct-sync.php'] ),
	'an upgrade deletes the settings an older version stored'
);

t_ok(
	false !== strpos( $wpcct_src['class-wpcct-sync.php'], 'maybe_upgrade' ),
	'and it runs once, gated on a stored version, not on every request'
);
