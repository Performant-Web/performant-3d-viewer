<?php
/**
 * Front-end markup of the performant/3d-viewer block. WordPress includes this file with $attributes set.
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

// The viewer markup is escaped in Viewer::render(); the wrapper attributes by get_block_wrapper_attributes().
echo \Performant\ThreeDViewer\Block::render( (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
