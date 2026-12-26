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
		'obj'  => 'model/obj',
	);

	/**
	 * Companion files a model needs (OBJ's material library). They are uploaded to the media library,
	 * but are not models: ProductModels and the viewer ignore them.
	 *
	 * @var array<string, string>
	 */
	const COMPANION_TYPES = array(
		'mtl' => 'model/mtl',
	);
}
