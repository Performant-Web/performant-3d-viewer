<?php
/**
 * Plugin Name:       Performant 3D Viewer for WooCommerce
 * Description:       3D model viewer for WordPress and WooCommerce: show GLB/glTF models with textures in product galleries, lightboxes and pages, fast on mobile.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-3d-viewer
 *
 * @package Performant\ThreeDViewer
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERF3D_VERSION', '0.1.0' );
define( 'PERF3D_FILE', __FILE__ );
define( 'PERF3D_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ThreeDViewer\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ThreeDViewer\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ThreeDViewer\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\ThreeDViewer\Plugin::class, 'boot' ) );

// SCRATCH (#48 self-check, never merged): translation loaded before init.
__( 'View in 3D', 'performant-3d-viewer' );
