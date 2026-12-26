<?php
/**
 * Reads the geometry of a Wavefront OBJ file a line at a time.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * OBJ parsing for ObjToGlb. Vertex data is kept as packed float32 strings (about 12 bytes a
 * vertex, not a PHP array of floats), and the file is read twice, as StlToGlb reads an STL.
 */
final class ObjReader {

	/**
	 * Status: more triangles than the limit.
	 */
	const TOO_MANY = 'too_many';

	/**
	 * Status: the file cannot be read.
	 */
	const UNREADABLE = 'unreadable';

	/**
	 * Status: no face with three valid corners.
	 */
	const NO_FACES = 'no_faces';

	/**
	 * First pass: the vertex data, the material file names and the triangles per material.
	 *
	 * @param string $path          The OBJ file.
	 * @param int    $max_triangles The most triangles allowed.
	 * @return array{positions: string, normals: string, uvs: string, mtllibs: string[], groups: array<string, int>}|string
	 *         The data, or ObjReader::TOO_MANY, UNREADABLE or NO_FACES.
	 */
	public static function read( string $path, int $max_triangles ) {
		$handle = self::open( $path );
		if ( null === $handle ) {
			return self::UNREADABLE;
		}
		$data  = array(
			'positions' => '',
			'normals'   => '',
			'uvs'       => '',
			'mtllibs'   => array(),
			'groups'    => array(),
		);
		$total = 0;
		foreach ( self::scan( $handle, true ) as $item ) {
			if ( 'f' === $item[0] ) {
				$count  = count( $item[2] );
				$total += $count;
				if ( $total > $max_triangles ) {
					fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return self::TOO_MANY;
				}
				$data['groups'][ $item[1] ] = ( $data['groups'][ $item[1] ] ?? 0 ) + $count;
			} elseif ( 'mtllib' === $item[0] ) {
				$data['mtllibs'] = array_merge( $data['mtllibs'], $item[1] );
			} else {
				$data[ $item[0] ] .= $item[1];
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( 0 === $total ) {
			return self::NO_FACES;
		}
		/**
		 * Shape for static analysis.
		 *
		 * @var array{positions: string, normals: string, uvs: string, mtllibs: string[], groups: array<string, int>} $data
		 */
		return $data;
	}

	/**
	 * Second pass: the triangles, in file order, indices resolved to 0-based.
	 *
	 * @param string $path The OBJ file.
	 * @return \Generator<int, array{0: string, 1: array<int, array{0: int, 1: int|null, 2: int|null}>}>
	 *         Each: the material name ('' before any usemtl) and three corners [v, vt|null, vn|null].
	 */
	public static function faces( string $path ): \Generator {
		$handle = self::open( $path );
		if ( null === $handle ) {
			return;
		}
		foreach ( self::scan( $handle, false ) as $item ) {
			if ( 'f' === $item[0] ) {
				foreach ( $item[2] as $triangle ) {
					yield array( $item[1], $triangle );
				}
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Open the file for reading.
	 *
	 * @param string $path The file.
	 * @return resource|null
	 */
	private static function open( string $path ) {
		$handle = is_file( $path ) && is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		return false === $handle ? null : $handle;
	}

	/**
	 * Parse the file into items: ['positions'|'normals'|'uvs', packed], ['mtllib', names] or
	 * ['f', material, triangles]. Indices are checked against the vertices read so far.
	 *
	 * @param resource $handle Open file.
	 * @param bool     $keep   Whether to pack vertex data (the first pass only).
	 * @return \Generator<int, array<int, mixed>>
	 */
	private static function scan( $handle, bool $keep ): \Generator {
		$counts   = array(
			'v'  => 0,
			'vt' => 0,
			'vn' => 0,
		);
		$material = '';
		while ( true ) {
			$line = self::next_line( $handle );
			if ( null === $line ) {
				break;
			}
			$words   = array_map( 'strval', (array) preg_split( '/\s+/', trim( $line ), -1, PREG_SPLIT_NO_EMPTY ) );
			$keyword = (string) ( $words[0] ?? '' );
			if ( 'v' === $keyword || 'vn' === $keyword || 'vt' === $keyword ) {
				$size   = 'vt' === $keyword ? 2 : 3;
				$floats = self::floats( $words, $size );
				if ( null === $floats ) {
					continue;
				}
				++$counts[ $keyword ];
				if ( $keep ) {
					$key = array(
						'v'  => 'positions',
						'vn' => 'normals',
						'vt' => 'uvs',
					);
					yield array( $key[ $keyword ], pack( 'g*', ...$floats ) );
				}
			} elseif ( 'f' === $keyword ) {
				$triangles = self::triangles( array_slice( $words, 1 ), $counts );
				if ( $triangles ) {
					yield array( 'f', $material, $triangles );
				}
			} elseif ( 'usemtl' === $keyword ) {
				$material = trim( (string) substr( trim( $line ), 6 ) );
			} elseif ( 'mtllib' === $keyword && $keep ) {
				yield array( 'mtllib', array_map( fn( $name ) => self::base_name( $name ), array_slice( $words, 1 ) ) );
			}
		}
	}

	/**
	 * The next line, or null at the end. A line over MAX_LINE bytes comes back empty.
	 *
	 * @param resource $handle Open file.
	 * @return string|null
	 */
	private static function next_line( $handle ): ?string {
		$line = fgets( $handle, StlReader::MAX_LINE );
		if ( false === $line ) {
			return null;
		}
		if ( strlen( $line ) === StlReader::MAX_LINE - 1 && "\n" !== substr( $line, -1 ) ) {
			while ( false !== ( $rest = fgets( $handle, StlReader::MAX_LINE ) ) && "\n" !== substr( $rest, -1 ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				continue;
			}
			return '';
		}
		return $line;
	}

	/**
	 * The first $size numbers after the keyword (extra values ignored), as floats.
	 *
	 * @param string[] $words The line's words.
	 * @param int      $size  How many.
	 * @return float[]|null Null if one is missing or not a number.
	 */
	private static function floats( array $words, int $size ): ?array {
		$floats = array();
		for ( $i = 1; $i <= $size; $i++ ) {
			if ( ! isset( $words[ $i ] ) || ! is_numeric( $words[ $i ] ) ) {
				return null;
			}
			$floats[] = (float) $words[ $i ];
		}
		return $floats;
	}

	/**
	 * A face's corners, fan-triangulated from the first. Empty if any corner is invalid.
	 *
	 * @param string[]           $corners Words like '1', '1/2', '1//3', '1/2/3'.
	 * @param array<string, int> $counts  Vertices, uvs and normals read so far.
	 * @return array<int, array<int, array<int, int|null>>>
	 */
	private static function triangles( array $corners, array $counts ): array {
		if ( count( $corners ) < 3 ) {
			return array();
		}
		$resolved = array();
		foreach ( $corners as $corner ) {
			$parts = explode( '/', $corner );
			$v     = self::resolve( $parts[0], $counts['v'] );
			$vt    = self::resolve( $parts[1] ?? '', $counts['vt'] );
			$vn    = self::resolve( $parts[2] ?? '', $counts['vn'] );
			if ( ! is_int( $v ) || false === $vt || false === $vn ) {
				return array();
			}
			$resolved[] = array( $v, $vt, $vn );
		}
		$triangles = array();
		for ( $i = 1, $n = count( $resolved ) - 1; $i < $n; $i++ ) {
			$triangles[] = array( $resolved[0], $resolved[ $i ], $resolved[ $i + 1 ] );
		}
		return $triangles;
	}

	/**
	 * One index as 0-based.
	 *
	 * @param string $word  The index text; '' means none.
	 * @param int    $count How many of that kind have been read.
	 * @return int|false|null The index; null for none ('' or out of range for the vertex), false when out of range.
	 */
	private static function resolve( string $word, int $count ) {
		if ( '' === $word ) {
			return null;
		}
		if ( ! preg_match( '/^-?\d+$/', $word ) ) {
			return false;
		}
		$index = (int) $word;
		$index = $index < 0 ? $count + $index : $index - 1;
		return ( $index >= 0 && $index < $count ) ? $index : false;
	}

	/**
	 * The file name without any folder.
	 *
	 * @param string $name A name or path from an mtllib line.
	 * @return string
	 */
	public static function base_name( string $name ): string {
		$parts = (array) preg_split( '#[\\\\/]#', $name );
		return (string) end( $parts );
	}
}
