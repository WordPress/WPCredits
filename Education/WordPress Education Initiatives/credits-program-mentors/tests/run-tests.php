<?php
/**
 * Test entry point. Run: php tests/run-tests.php
 *
 * @package CreditsProgramMentors
 */

// Load the stubbed WordPress functions and the test cases, then print the summary.
require __DIR__ . '/harness.php';
require __DIR__ . '/test-language-filter.php';
require __DIR__ . '/test-site-list.php';
require __DIR__ . '/test-clean-up.php';
require __DIR__ . '/test-plain-text.php';

t_report();
