<?php
/**
 * Builds a GLB's materials, textures and embedded images from the MTL values of each OBJ group.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * The glTF material side of ObjToGlb (SPEC §12 F7). Static, no hooks. It reads texture files and
 * returns the JSON and the bytes; ObjToGlb places the bytes in the BIN chunk.
 */
final class ObjMaterials {

	/**
	 * Build the materials, textures and images for the groups.
	 *
	 * @param array<int, array<string, mixed>>    $groups    Each group's name and uv flag, in file order.
	 * @param array<string, array<string, mixed>> $materials Resolved materials by usemtl name.
	 * @param int                                 $offset    Where the first embedded image starts in the BIN chunk.
	 * @return array{materials: array<int, array<string, mixed>>, textures: array<int, array<string, int>>, images: array<int, array<string, mixed>>, bufferViews: array<int, array<string, int>>, blobs: string[], end: int}
	 *         The image bufferViews follow the groups' views; blobs are the image bytes, each padded to 4.
	 */
	public static function build( array $groups, array $materials, int $offset ): array {
		$found = array();
		$list  = array();
		foreach ( $groups as $group ) {
			$list[] = self::material( $group, $materials[ $group['name'] ] ?? null, $found );
		}
		$out = array(
			'materials'   => $list,
			'textures'    => array(),
			'images'      => array(),
			'bufferViews' => array(),
			'blobs'       => array(),
			'end'         => $offset,
		);
		foreach ( $found as $n => $image ) {
			$size = strlen( $image['bytes'] );
			$pad  = ( 4 - $size % 4 ) % 4;

			$out['images'][] = array(
				'bufferView' => count( $groups ) + $n,
				'mimeType'   => $image['mime'],
			);

			$out['textures'][] = array( 'source' => $n );

			$out['bufferViews'][] = array(
				'buffer'     => 0,
				'byteOffset' => $out['end'],
				'byteLength' => $size,
			);

			$out['blobs'][] = $image['bytes'] . str_repeat( "\0", $pad );

			$out['end'] += $size + $pad;
		}
		return $out;
	}

	/**
	 * A group's glTF material. The default (light grey, non-metallic, half rough, double-sided) when
	 * the group has no entry. A PNG or JPEG texture is embedded only when the group has uvs.
	 *
	 * @param array<string, mixed>              $group    From ObjToGlb::scan().
	 * @param array<string, mixed>|null         $material The resolved material, if any.
	 * @param array<int, array<string, string>> $images   Embedded images so far; one is added for a texture.
	 * @return array<string, mixed>
	 */
	private static function material( array $group, ?array $material, array &$images ): array {
		$pbr = array(
			'baseColorFactor' => array( 0.8, 0.8, 0.8, 1 ),
			'metallicFactor'  => 0,
			'roughnessFactor' => 0.5,
		);
		$out = array(
			'name'                 => '' === $group['name'] ? 'OBJ default' : $group['name'],
			'pbrMetallicRoughness' => $pbr,
			'doubleSided'          => true,
		);
		if ( null === $material ) {
			return $out;
		}
		$bytes = '';
		if ( $group['uv'] && in_array( $material['texture_mime'], array( 'image/png', 'image/jpeg' ), true ) && '' !== $material['texture'] && is_readable( $material['texture'] ) ) {
			$bytes = (string) file_get_contents( $material['texture'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local image.
		}
		$color = $material['kd'] ?? ( '' === $bytes ? array( 0.8, 0.8, 0.8 ) : array( 1, 1, 1 ) );
		$out['pbrMetallicRoughness']['baseColorFactor'] = array( $color[0], $color[1], $color[2], $material['opacity'] );
		if ( '' !== $bytes ) {
			$images[] = array(
				'mime'  => $material['texture_mime'],
				'bytes' => $bytes,
			);

			$out['pbrMetallicRoughness']['baseColorTexture'] = array( 'index' => count( $images ) - 1 );
		}
		if ( $material['opacity'] < 1 ) {
			$out['alphaMode'] = 'BLEND';
		}
		return $out;
	}
}
