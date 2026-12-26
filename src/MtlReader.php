<?php
/**
 * Reads the materials of a Wavefront MTL file.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * MTL parsing for ObjToGlb: the diffuse colour, opacity and diffuse texture of each material.
 */
final class MtlReader {

	/**
	 * Materials by name.
	 *
	 * @param string $path The MTL file.
	 * @return array<string, array{kd: float[]|null, opacity: float, texture: string}> Empty if unreadable.
	 */
	public static function read( string $path ): array {
		$handle = is_file( $path ) && is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return array();
		}
		$materials = array();
		$current   = null;
		$skip      = false;
		for ( $line = fgets( $handle, StlReader::MAX_LINE ); false !== $line; $line = fgets( $handle, StlReader::MAX_LINE ) ) {
			$line  = trim( $line );
			$words = array_map( 'strval', (array) preg_split( '/\s+/', $line, -1, PREG_SPLIT_NO_EMPTY ) );
			$key   = strtolower( (string) ( $words[0] ?? '' ) );
			if ( 'newmtl' === $key ) {
				$name    = trim( substr( $line, 6 ) );
				$skip    = isset( $materials[ $name ] );
				$current = $name;
				if ( ! $skip ) {
					$materials[ $name ] = array(
						'kd'      => null,
						'opacity' => 1.0,
						'texture' => '',
					);
				}
			} elseif ( null !== $current && ! $skip ) {
				self::apply( $materials[ $current ], $key, array_slice( $words, 1 ) );
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		/**
		 * Shape for static analysis.
		 *
		 * @var array<string, array{kd: float[]|null, opacity: float, texture: string}> $materials
		 */
		return $materials;
	}

	/**
	 * Apply one line to a material.
	 *
	 * @param array<string, mixed> $material The material.
	 * @param string               $key      The lower-cased keyword.
	 * @param string[]             $args     The words after it.
	 * @return void
	 */
	private static function apply( array &$material, string $key, array $args ): void {
		if ( 'kd' === $key && count( $args ) >= 3 && is_numeric( $args[0] ) && is_numeric( $args[1] ) && is_numeric( $args[2] ) ) {
			$material['kd'] = array_map( array( self::class, 'clamp' ), array_map( 'floatval', array_slice( $args, 0, 3 ) ) );
		} elseif ( 'd' === $key && isset( $args[0] ) && is_numeric( $args[0] ) ) {
			$material['opacity'] = self::clamp( (float) $args[0] );
		} elseif ( 'tr' === $key && isset( $args[0] ) && is_numeric( $args[0] ) ) {
			$material['opacity'] = self::clamp( 1 - (float) $args[0] );
		} elseif ( 'map_kd' === $key && $args ) {
			$material['texture'] = ObjReader::base_name( (string) end( $args ) );
		}
	}

	/**
	 * Limit a number to 0–1.
	 *
	 * @param float $value The number.
	 * @return float
	 */
	private static function clamp( float $value ): float {
		return max( 0.0, min( 1.0, $value ) );
	}
}
