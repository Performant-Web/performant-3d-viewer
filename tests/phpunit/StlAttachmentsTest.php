<?php
/**
 * StlAttachments: an uploaded STL gets a GLB beside it, recorded in its metadata and deleted with it.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\StlAttachments;
use WP_UnitTestCase;

require_once __DIR__ . '/StlFixtures.php';

/**
 * Covers src/StlAttachments.php.
 */
class StlAttachmentsTest extends WP_UnitTestCase {

	/**
	 * Attachments made by the test, deleted with their files in tear_down.
	 *
	 * @var int[]
	 */
	private array $attachments = array();

	/**
	 * Other files made by the test.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( 'edit_products' );
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	public function test_an_uploaded_stl_gets_a_glb_beside_it_and_keeps_its_bytes() {
		$bytes = StlFixtures::binary( StlFixtures::cube() );
		$id    = $this->upload( $bytes );
		$stl   = (string) get_attached_file( $id );
		$meta  = wp_get_attachment_metadata( $id );

		$this->assertSame( $stl . '.glb', $this->glb_path( $meta ) );
		$this->assertSame( _wp_relative_upload_path( $stl ) . '.glb', $meta['perf3d_glb'] );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$glb = StlFixtures::read_glb( (string) file_get_contents( $stl . '.glb' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$this->assertSame( 36, $glb['json']['accessors'][0]['count'] );
		$this->assertSame( $bytes, file_get_contents( $stl ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$this->assertSame( array( $stl, $stl . '.glb' ), $this->files_beside( $stl ) );
	}

	public function test_deleting_the_attachment_deletes_the_glb() {
		$id  = $this->upload( StlFixtures::ascii( StlFixtures::cube() ) );
		$stl = (string) get_attached_file( $id );
		$this->assertFileExists( $stl . '.glb' );

		wp_delete_attachment( $id, true );

		$this->assertFileDoesNotExist( $stl . '.glb' );
		$this->assertFileDoesNotExist( $stl );
	}

	public function test_a_taken_name_gets_a_number_and_generating_again_replaces_the_glb() {
		$id  = $this->upload( StlFixtures::binary( StlFixtures::cube() ) );
		$stl = (string) get_attached_file( $id );
		file_put_contents( $stl . '-1.glb', 'not ours' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $stl . '-1.glb';

		// Someone else's file now holds the first name.
		wp_update_attachment_metadata( $id, array() );
		$this->files[] = $stl . '.glb';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $stl ) );
		$this->assertSame( $stl . '-2.glb', $this->glb_path( wp_get_attachment_metadata( $id ) ) );

		// Generating again deletes the GLB it made, then takes the first free name.
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $stl ) );
		$this->assertSame( $stl . '-2.glb', $this->glb_path( wp_get_attachment_metadata( $id ) ) );
		$this->assertSame( array( $stl, $stl . '-1.glb', $stl . '-2.glb', $stl . '.glb' ), $this->files_beside( $stl ) );
		$this->assertSame( 'not ours', file_get_contents( $stl . '-1.glb' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
	}

	public function test_over_the_limit_records_the_cause_and_leaves_no_glb() {
		add_filter( 'perf3d_stl_max_triangles', static fn() => 5 );
		$id   = $this->upload( StlFixtures::binary( StlFixtures::cube() ) );
		$stl  = (string) get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );

		$this->assertSame( 'The STL has more than 5 triangles', $meta['perf3d_glb_error'] );
		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertSame( array( $stl ), $this->files_beside( $stl ) );
	}

	public function test_a_corrupt_file_records_the_cause_and_leaves_no_glb() {
		$id   = $this->upload( "solid broken\nfacet normal 0 0 1\nouter loop\nvertex 0 0 0\nendloop\nendfacet\n" );
		$stl  = (string) get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );

		$this->assertSame( 'The STL file could not be read', $meta['perf3d_glb_error'] );
		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertSame( array( $stl ), $this->files_beside( $stl ) );
	}

	public function test_other_attachments_are_left_alone() {
		$id                  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->attachments[] = $id;
		$meta                = wp_get_attachment_metadata( $id );

		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$this->assertSame( $meta, StlAttachments::convert( $meta, $id ) );
	}

	/**
	 * Upload STL bytes as a media library attachment, the way core does: copy, insert, generate metadata.
	 *
	 * @param string $bytes The STL.
	 * @return int Attachment ID.
	 */
	private function upload( $bytes ) {
		$path = get_temp_dir() . 'perf3d-' . wp_generate_password( 6, false, false ) . '.stl';
		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = self::factory()->attachment->create_upload_object( $path );
		wp_delete_file( $path );
		$this->assertSame( 'model/stl', get_post_mime_type( $id ) );
		$this->attachments[] = $id;
		return $id;
	}

	/**
	 * The absolute path recorded in perf3d_glb, which must exist.
	 *
	 * @param mixed $meta Attachment metadata.
	 * @return string
	 */
	private function glb_path( $meta ) {
		$this->assertIsArray( $meta );
		$this->assertArrayHasKey( 'perf3d_glb', $meta );
		$path = path_join( wp_get_upload_dir()['basedir'], $meta['perf3d_glb'] );
		$this->assertFileExists( $path );
		return $path;
	}

	/**
	 * Files in the STL's folder whose names start with the STL's: no temporary files left behind.
	 *
	 * @param string $stl Path to the STL.
	 * @return string[]
	 */
	private function files_beside( $stl ) {
		$files = (array) glob( $stl . '*' );
		sort( $files );
		return $files;
	}
}
