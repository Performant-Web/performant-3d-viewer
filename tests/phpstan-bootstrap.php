<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\ThreeDViewer
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-3d-viewer/performant-3d-viewer.php' );

// Elementor isn't installed here: the test stand-ins give PHPStan the classes the widget extends (SPEC F12).
require_once __DIR__ . '/phpunit/stubs/elementor.php';
