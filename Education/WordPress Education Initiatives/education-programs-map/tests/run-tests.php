<?php
/**
 * Test entry point. Run: php tests/run-tests.php
 *
 * @package Education_Programs_Map
 */

// The harness defines ABSPATH and the WordPress stubs the tests rely on.
require __DIR__ . '/harness.php';
require __DIR__ . '/test-campus-connect-central.php';
require __DIR__ . '/test-airtable-sync.php';
require __DIR__ . '/test-feed-sync.php';

t_report();
