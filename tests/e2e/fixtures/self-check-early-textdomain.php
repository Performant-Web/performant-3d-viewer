<?php
/**
 * Test-only must-use plugin for tests/e2e/org/textdomain.spec.ts (performant-3d-viewer#48): translates one
 * of our strings at load, before `init`, so the spec can prove it catches the early text-domain notice (P6).
 * The spec copies this file into the tests site's mu-plugins and removes it however the test ends.
 * tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

__( 'View in 3D', 'performant-3d-viewer' );
