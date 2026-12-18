<?php
/**
 * Test entry point. Run: php tests/run-tests.php
 *
 * @package Find_Your_Team
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

require __DIR__ . '/harness.php';
require __DIR__ . '/test-option-fallback.php';
require __DIR__ . '/test-defaults.php';
require __DIR__ . '/test-scoring.php';

conttema_t_report();
