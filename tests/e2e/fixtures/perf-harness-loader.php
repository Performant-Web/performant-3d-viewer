<?php
/**
 * Must-use loader for perf-harness.php (test-only, performant-3d-viewer#36).
 * Copied into the tests site's wp-content/mu-plugins by tests/e2e/org/frontend-zero.spec.ts,
 * and removed by it however the spec ends.
 *
 * @package Performant\ThreeDViewer
 */

require WP_PLUGIN_DIR . '/performant-3d-viewer/tests/e2e/fixtures/perf-harness.php';
