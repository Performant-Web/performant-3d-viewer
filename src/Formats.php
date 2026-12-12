<?php
/**
 * The 3D file formats the plugin handles, in one place.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * File extensions and their MIME types.
 */
final class Formats {

	/**
	 * Extension => MIME type.
	 *
	 * @var array<string, string>
	 */
	const MIME_TYPES = array(
		'glb'  => 'model/gltf-binary',
		'gltf' => 'model/gltf+json',
		'stl'  => 'model/stl',
	);
}
