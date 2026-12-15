<?php
/**
 * Uninstall: removes our meta and the GLBs we made from STL files, on every site; never the
 * store's uploaded files (SPEC §10). The work is in src/Uninstaller.php.
 *
 * @package Performant\ThreeDViewer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ThreeDViewer\Autoloader::register( __DIR__ . '/src' );

Performant\ThreeDViewer\Uninstaller::run();
