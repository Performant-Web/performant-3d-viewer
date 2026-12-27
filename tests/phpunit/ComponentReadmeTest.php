<?php
/**
 * The component README, src/README.md, has a row for every class and every script (STANDARDS §10.7).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Fails, naming the file, when a class in src/ or a script in assets/js/ is missing from src/README.md.
 */
class ComponentReadmeTest extends WP_UnitTestCase {

	public function test_the_readme_exists() {
		$this->assertFileExists( PERF3D_DIR . '/src/README.md', 'Add src/README.md: one row per class and script (STANDARDS §10.7).' );
	}

	public function test_every_class_has_a_row() {
		$readme = $this->readme();
		$src    = PERF3D_DIR . '/src/';
		$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, RecursiveDirectoryIterator::SKIP_DOTS ) );
		$count  = 0;
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			// src/Admin/ProductPanel.php is `Admin\ProductPanel`.
			$relative = substr( $file->getPathname(), strlen( $src ) );
			$name     = str_replace( '/', '\\', substr( $relative, 0, -4 ) );
			// The row's first cell is the name: a mention inside another row (ProductPanel's text) is not a row.
			$this->assertStringContainsString( '| `' . $name . '` |', $readme, "src/{$relative} has no row in src/README.md: add `{$name}` as the first cell of its own row, with its job, hooks, inputs and outputs, and tests." );
			++$count;
		}
		$this->assertGreaterThan( 0, $count );
	}

	public function test_every_script_has_a_row() {
		$readme  = $this->readme();
		$scripts = glob( PERF3D_DIR . '/assets/js/*.js' );
		$this->assertNotEmpty( $scripts );
		foreach ( (array) $scripts as $script ) {
			$name = basename( $script );
			$this->assertStringContainsString( '`' . $name . '`', $readme, "assets/js/{$name} has no row in src/README.md: add `{$name}` with its job, inputs and outputs, and tests." );
		}
	}

	/**
	 * The README's text, or '' when it is missing.
	 */
	private function readme(): string {
		$path = PERF3D_DIR . '/src/README.md';
		return is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}
}
