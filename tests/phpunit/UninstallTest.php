<?php
/**
 * Uninstall: removes our meta and the GLBs we made, keeps the store's files (SPEC §10, issue #27).
 *
 * The keys are literals on purpose: a renamed key must fail here, not be "cleaned" by the rename.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Uninstaller;
use RuntimeException;
use WP_UnitTestCase;

require_once __DIR__ . '/StlFixtures.php';

/**
 * Covers uninstall.php and src/Uninstaller.php.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Attachments made by the test, deleted with their files in tear_down.
	 *
	 * @var int[]
	 */
	private array $attachments = array();

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'edit_products' );
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	public function test_uninstall_removes_every_model_list_and_keeps_the_attachments_and_files() {
		$glb      = $this->upload( 'model.glb', 'glTF' . pack( 'VV', 2, 12 ) );
		$poster   = $this->upload( 'poster.jpg', (string) file_get_contents( DIR_TESTDATA . '/images/canola.jpg' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$products = self::factory()->post->create_many( 2, array( 'post_type' => 'product' ) );
		foreach ( $products as $product ) {
			update_post_meta(
				$product,
				'_perf3d_models',
				array(
					array(
						'id'     => $glb,
						'poster' => $poster,
						'after'  => 1,
					),
				)
			);
		}
		update_post_meta( $products[0], '_price', '10' );

		Uninstaller::run();

		$this->assertSame( 0, $this->meta_rows( '_perf3d_models' ) );
		$this->assertSame( '10', get_post_meta( $products[0], '_price', true ) );
		foreach ( array( $glb, $poster ) as $id ) {
			$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
			$this->assertFileExists( (string) get_attached_file( $id ) );
		}
	}

	public function test_uninstall_removes_the_glb_made_from_an_stl_and_its_metadata_and_keeps_the_stl() {
		$id   = $this->upload( 'part.stl', StlFixtures::binary( StlFixtures::cube() ) );
		$stl  = (string) get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertFileExists( $stl . '.glb' );
		$meta['perf3d_glb_error'] = 'left by an earlier conversion';
		wp_update_attachment_metadata( $id, $meta );
		$bytes = file_get_contents( $stl ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.

		Uninstaller::run();

		$this->assertFileDoesNotExist( $stl . '.glb' );
		$this->assertSame( $bytes, file_get_contents( $stl ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$meta = wp_get_attachment_metadata( $id );
		$this->assertIsArray( $meta );
		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
	}

	public function test_uninstall_php_runs_the_uninstaller() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, '_perf3d_models', array() );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-3d-viewer/performant-3d-viewer.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core's constant, as uninstall_plugin() defines it.
		}

		require PERF3D_DIR . '/uninstall.php';

		$this->assertSame( 0, $this->meta_rows( '_perf3d_models' ) );
	}

	public function test_on_a_network_every_site_is_cleaned() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs PHPUnit on a network too).' );
		}
		$sites = self::factory()->blog->create_many( 2 );
		foreach ( array_merge( array( get_current_blog_id() ), $sites ) as $site ) {
			$this->add_models_on( $site );
		}

		Uninstaller::run();

		foreach ( array_merge( array( get_current_blog_id() ), $sites ) as $site ) {
			switch_to_blog( $site );
			$rows = $this->meta_rows( '_perf3d_models' );
			restore_current_blog();
			$this->assertSame( 0, $rows, "Site {$site} still has _perf3d_models." );
		}
	}

	public function test_on_a_network_a_failing_site_restores_the_current_blog_and_the_others_are_cleaned() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (bin/check runs PHPUnit on a network too).' );
		}
		$main  = get_current_blog_id();
		$sites = self::factory()->blog->create_many( 2 );
		foreach ( $sites as $site ) {
			$this->add_models_on( $site );
		}
		$failing = $sites[0];
		add_action(
			'delete_post_meta',
			static function () use ( $failing ) {
				if ( get_current_blog_id() === $failing ) {
					throw new RuntimeException( 'site failed' );
				}
			}
		);

		$thrown = null;
		try {
			Uninstaller::run();
		} catch ( RuntimeException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( RuntimeException::class, $thrown, 'The failure is reported, not swallowed.' );
		$this->assertSame( $main, get_current_blog_id() );
		$this->assertFalse( ms_is_switched() );
		switch_to_blog( $sites[1] );
		$rows = $this->meta_rows( '_perf3d_models' );
		restore_current_blog();
		$this->assertSame( 0, $rows, 'A site after the failing one is still cleaned.' );
	}

	/**
	 * A product with a model list on another site.
	 *
	 * @param int $site Site ID.
	 */
	private function add_models_on( int $site ): void {
		switch_to_blog( $site );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta(
			$product,
			'_perf3d_models',
			array(
				array(
					'id'     => 1,
					'poster' => 0,
					'after'  => 0,
				),
			)
		);
		restore_current_blog();
	}

	/**
	 * Rows with this meta key in the current site's postmeta.
	 *
	 * @param string $key Meta key.
	 */
	private function meta_rows( string $key ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Upload a file through core, as the media library does, so its metadata is generated.
	 *
	 * @param string $name  File name.
	 * @param string $bytes Content.
	 */
	private function upload( string $name, string $bytes ): int {
		$path = get_temp_dir() . 'perf3d-' . wp_generate_password( 6, false, false ) . '-' . $name;
		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = self::factory()->attachment->create_upload_object( $path );
		wp_delete_file( $path );
		$this->assertIsInt( $id );
		$this->attachments[] = $id;
		return $id;
	}
}
