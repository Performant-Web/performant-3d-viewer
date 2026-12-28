<?php
/**
 * Copy diagnostics: our facts in Site Health → Info (issue #54).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Admin\SiteHealth;
use Performant\ThreeDViewer\Formats;
use Performant\ThreeDViewer\ProductModels;
use WP_UnitTestCase;

/**
 * Covers Admin\SiteHealth.
 */
class SiteHealthTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perf3d_max_models' );
		remove_all_filters( 'perf3d_upload_capability' );
		parent::tear_down();
	}

	private function product_with( string $file, string $mime, string $title = 'A product' ): int {
		$product = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => $title,
			)
		);
		$model   = self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_mime_type' => $mime,
				'post_parent'    => $product,
			)
		);
		ProductModels::set(
			$product,
			array(
				array(
					'id'     => $model,
					'poster' => 0,
					'after'  => 0,
				),
			)
		);
		return $product;
	}

	/**
	 * The section's fields, as Site Health gets them.
	 *
	 * @return array<string, array{label: string, value: mixed}>
	 */
	private function fields(): array {
		$info = SiteHealth::add_section( array( 'wp-core' => array() ) );
		$this->assertArrayHasKey( 'wp-core', $info, 'Core\'s sections stay.' );
		$this->assertArrayHasKey( SiteHealth::SECTION, $info );
		$this->assertSame( 'Performant 3D Viewer', $info[ SiteHealth::SECTION ]['label'] );
		return $info[ SiteHealth::SECTION ]['fields'];
	}

	public function test_the_section_has_every_field() {
		$fields = $this->fields();
		foreach ( array( 'version', 'model_viewer', 'woocommerce', 'hpos', 'products', 'glb', 'gltf', 'stl', 'theme', 'gallery_slider', 'gallery_lightbox', 'site' ) as $key ) {
			$this->assertArrayHasKey( $key, $fields, "The {$key} field is missing." );
			$this->assertNotSame( '', (string) $fields[ $key ]['label'] );
		}
		$this->assertSame( PERF3D_VERSION, $fields['version']['value'] );
		$this->assertStringContainsString( '4.4.0', (string) $fields['model_viewer']['value'] );
		$this->assertSame( wp_get_theme()->get( 'Name' ), $fields['theme']['value'] );
	}

	public function test_counts_products_with_models_and_models_per_format() {
		$this->product_with( 'chair.glb', 'model/gltf-binary' );
		$this->product_with( 'bracket.stl', 'model/stl' );

		$fields = $this->fields();
		$this->assertSame( '2', $fields['products']['value'] );
		$this->assertSame( '1', $fields['glb']['value'] );
		$this->assertSame( '0', $fields['gltf']['value'] );
		$this->assertSame( '1', $fields['stl']['value'] );
	}

	public function test_no_models_is_zero_not_an_error() {
		$fields = $this->fields();
		$this->assertSame( '0', $fields['products']['value'] );
		$this->assertSame( '0', $fields['glb']['value'] );
		$this->assertSame( '0', $fields['gltf']['value'] );
		$this->assertSame( '0', $fields['stl']['value'] );
	}

	public function test_the_copied_text_says_0_not_undefined() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
		$text = \WP_Debug_Data::format( SiteHealth::add_section( array() ), 'debug' );
		$this->assertStringContainsString( "\nproducts: 0\n", $text );
		$this->assertStringContainsString( "\nstl: 0\n", $text );
		$this->assertStringNotContainsString( 'undefined', $text );
	}

	public function test_filtered_values_show_only_when_a_filter_changes_them() {
		$fields = $this->fields();
		$this->assertArrayNotHasKey( 'max_models', $fields );
		$this->assertArrayNotHasKey( 'upload_capability', $fields );

		add_filter( 'perf3d_max_models', static fn() => 3 );
		add_filter( 'perf3d_upload_capability', static fn() => 'manage_options' );
		$fields = $this->fields();
		$this->assertSame( '3', $fields['max_models']['value'] );
		$this->assertSame( 'manage_options', $fields['upload_capability']['value'] );
	}

	private function attachment_for( int $product, string $file, string $mime ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_mime_type' => $mime,
				'post_parent'    => $product,
			)
		);
	}

	/**
	 * Replaces the product's models with these attachments, in one call (ProductModels::set replaces them all).
	 *
	 * @param int   $product        Product ID.
	 * @param array $attachment_ids Attachment IDs.
	 */
	private function set_models( int $product, array $attachment_ids ): void {
		ProductModels::set(
			$product,
			array_map(
				static fn( $id ) => array(
					'id'     => $id,
					'poster' => 0,
					'after'  => 0,
				),
				$attachment_ids
			)
		);
	}

	/**
	 * Counts posts with the query, in every status a store can hold (trash included), as the reference for the counts.
	 *
	 * @param array<string, mixed> $args WP_Query arguments.
	 */
	private function store_count( array $args ): int {
		$query = array(
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'inherit' ),
		);
		return count( get_posts( array_merge( $query, $args ) ) );
	}

	/**
	 * Products in each status with models, a product without, a page holding the meta key, and an image.
	 */
	private function build_mixed_store(): void {
		$this->product_with( 'chair.glb', 'model/gltf-binary' );

		$bracket = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->set_models(
			$bracket,
			array(
				$this->attachment_for( $bracket, 'bracket.stl', 'model/stl' ),
				$this->attachment_for( $bracket, 'bracket.obj', 'model/obj' ),
			)
		);

		$draft = $this->product_with( 'lamp.gltf', 'model/gltf+json' );
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$trashed = $this->product_with( 'vase.glb', 'model/gltf-binary' );
		wp_trash_post( $trashed );

		self::factory()->post->create( array( 'post_type' => 'product' ) );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		add_post_meta(
			$page,
			ProductModels::META_KEY,
			array(
				array(
					'id'     => 0,
					'poster' => 0,
					'after'  => 0,
				),
			)
		);

		self::factory()->attachment->create(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	/**
	 * Each count on the screen and in the copied text equals a query of the store, not the SQL the count uses.
	 */
	public function test_counts_equal_the_store_for_a_mixed_store() {
		$this->build_mixed_store();

		$expected = array(
			'products' => $this->store_count(
				array(
					'post_type'  => 'product',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A test reference over a few posts.
						array(
							'key'     => ProductModels::META_KEY,
							'compare' => 'EXISTS',
						),
					),
				)
			),
		);
		foreach ( Formats::MIME_TYPES as $ext => $mime ) {
			$expected[ $ext ] = $this->store_count(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => $mime,
				)
			);
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
		$fields = $this->fields();
		$text   = \WP_Debug_Data::format( SiteHealth::add_section( array() ), 'debug' );
		foreach ( $expected as $key => $count ) {
			$this->assertGreaterThan( 0, $count, "The store has no {$key} to compare, so the test proves nothing." );
			$this->assertSame( (string) $count, $fields[ $key ]['value'], "{$key} on the screen differs from the store." );
			$this->assertStringContainsString( "\n{$key}: {$count}\n", $text, "{$key} in the copied text differs from the store." );
		}
	}

	public function test_nothing_personal_only_the_home_scheme_and_host() {
		update_option( 'home', 'https://shop.example.com/sub/dir' );
		$this->product_with( 'secret-prototype.glb', 'model/gltf-binary', 'Secret Prototype Title' );

		$fields = $this->fields();
		$this->assertSame( 'https://shop.example.com', $fields['site']['value'] );
		foreach ( $fields as $key => $field ) {
			$value = (string) ( is_array( $field['value'] ) ? wp_json_encode( $field['value'] ) : $field['value'] );
			$this->assertStringNotContainsString( 'Secret Prototype', $value, "{$key} holds a product title." );
			$this->assertStringNotContainsString( 'secret-prototype', $value, "{$key} holds a file name." );
			$this->assertStringNotContainsString( '/sub/dir', $value, "{$key} holds a URL path." );
			if ( 'site' !== $key ) {
				$this->assertStringNotContainsString( '://', $value, "{$key} holds a URL." );
			}
		}
	}

	public function test_registered_on_debug_information_in_the_admin_only() {
		SiteHealth::register();
		$this->assertSame( 10, has_filter( 'debug_information', array( SiteHealth::class, 'add_section' ) ) );
		remove_filter( 'debug_information', array( SiteHealth::class, 'add_section' ) );
	}

	public function test_the_counts_run_only_when_the_section_is_built() {
		global $wpdb;
		$this->product_with( 'chair.glb', 'model/gltf-binary' );
		$before = $wpdb->num_queries;
		SiteHealth::register();
		remove_filter( 'debug_information', array( SiteHealth::class, 'add_section' ) );
		$this->assertSame( $before, $wpdb->num_queries, 'Registering the filter runs no query.' );
	}

	/**
	 * Each test that defines ELEMENTOR_VERSION runs in its own process: a constant cannot be undefined, so it would
	 * leak into every later test and make this one order-dependent.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_without_elementor_there_is_no_elementor_line() {
		$this->assertFalse( defined( 'ELEMENTOR_VERSION' ) );
		$this->assertArrayNotHasKey( 'elementor', $this->fields() );
	}

	/**
	 * An Elementor older than 3.5.0 gets the line, marked not available. Runs in its own process (see above).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_elementor_below_the_minimum_says_not_available() {
		define( 'ELEMENTOR_VERSION', '3.0.0' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Elementor's own constant.
		$fields = $this->fields();
		$this->assertSame( 'Elementor widget', $fields['elementor']['label'] );
		$this->assertSame( 'Not available', $fields['elementor']['value'] );
		$this->assertSame( 'unavailable', $fields['elementor']['debug'] );
	}

	/**
	 * Elementor 3.5.0, the minimum, gets the line marked available. Runs in its own process (see above).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_elementor_at_the_minimum_says_available() {
		define( 'ELEMENTOR_VERSION', '3.5.0' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Elementor's own constant.
		$fields = $this->fields();
		$this->assertSame( 'Elementor widget', $fields['elementor']['label'] );
		$this->assertSame( 'Available', $fields['elementor']['value'] );
		$this->assertSame( 'available', $fields['elementor']['debug'] );
	}
}
