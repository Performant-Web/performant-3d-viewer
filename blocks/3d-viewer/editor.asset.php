<?php
/**
 * Dependencies of editor.js, in the format @wordpress/scripts writes (there is no build step here).
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-i18n' ),
	'version'      => PERF3D_VERSION,
);
