<?php
/**
 * Reads the triangles of a binary or ASCII STL file, a chunk or a line at a time.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * STL parsing for StlToGlb. Each triangle is 12 floats: the file's normal (0–2), then three
 * vertices (3–11), every value rounded to float32 as the GLB stores it.
 */
final class StlReader {

	/**
	 * Binary STL triangles read at a time (50 bytes each, so about 400 KB).
	 */
	const CHUNK_TRIANGLES = 8192;

	/**
	 * Longest ASCII line read. Real lines are under 100 bytes; this caps memory on a broken file.
	 */
	const MAX_LINE = 1024;

	/**
	 * A binary STL's triangles. The per-face colour bits are ignored.
	 *
	 * @param resource $handle Open file, positioned after the 84-byte header.
	 * @param int      $count  Triangle count from the header.
	 * @return \Generator<int, float[]>
	 * @throws \UnexpectedValueException The file is cut short.
	 */
	public static function binary( $handle, int $count ): \Generator {
		for ( $left = $count; $left > 0; $left -= $n ) {
			$n     = min( $left, self::CHUNK_TRIANGLES );
			$chunk = (string) fread( $handle, 50 * $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( strlen( $chunk ) !== 50 * $n ) {
				throw new \UnexpectedValueException( 'The STL is cut short.' );
			}
			for ( $i = 0; $i < $n; $i++ ) {
				yield array_values( (array) unpack( 'g12', $chunk, 50 * $i ) );
			}
		}
	}

	/**
	 * An ASCII STL's triangles: 'facet normal x y z', three 'vertex x y z', 'endfacet'.
	 * Other lines ('solid', 'outer loop', 'endloop', 'endsolid') are skipped.
	 *
	 * @param resource $handle Open file, at the start.
	 * @return \Generator<int, float[]>
	 * @throws \UnexpectedValueException A facet without three vertices, or a word where a number belongs.
	 */
	public static function ascii( $handle ): \Generator {
		$facet = null;
		for ( $line = fgets( $handle, self::MAX_LINE ); false !== $line; $line = fgets( $handle, self::MAX_LINE ) ) {
			$words = (array) preg_split( '/\s+/', trim( $line ), -1, PREG_SPLIT_NO_EMPTY );
			$words = array_map( 'strval', $words );
			$word  = strtolower( (string) ( $words[0] ?? '' ) );
			if ( 'facet' === $word ) {
				$facet = self::numbers( $words, 2, true );
			} elseif ( 'vertex' === $word && null !== $facet ) {
				$facet = array_merge( $facet, self::numbers( $words, 1, false ) );
			} elseif ( 'endfacet' === $word ) {
				if ( null === $facet || 12 !== count( $facet ) ) {
					throw new \UnexpectedValueException( 'A facet does not have three vertices.' );
				}
				yield $facet;
				$facet = null;
			} elseif ( 'vertex' === $word ) {
				throw new \UnexpectedValueException( 'A vertex outside a facet.' );
			}
		}
		if ( null !== $facet ) {
			throw new \UnexpectedValueException( 'The STL is cut short.' );
		}
	}

	/**
	 * Three numbers from a line's words, as float32.
	 *
	 * @param string[] $words    The line's words.
	 * @param int      $from     Index of the first number.
	 * @param bool     $optional Whether missing numbers mean zero (a facet with no normal).
	 * @return float[]
	 * @throws \UnexpectedValueException A word that is not a number.
	 */
	private static function numbers( array $words, int $from, bool $optional ): array {
		if ( $optional && count( $words ) < $from + 3 ) {
			return array( 0.0, 0.0, 0.0 );
		}
		$numbers = array();
		for ( $i = $from; $i < $from + 3; $i++ ) {
			if ( ! isset( $words[ $i ] ) || ! is_numeric( $words[ $i ] ) ) {
				throw new \UnexpectedValueException( 'A number is missing or malformed.' );
			}
			$float     = unpack( 'g', pack( 'g', (float) $words[ $i ] ) );
			$numbers[] = is_array( $float ) ? (float) $float[1] : NAN;
		}
		return $numbers;
	}
}
