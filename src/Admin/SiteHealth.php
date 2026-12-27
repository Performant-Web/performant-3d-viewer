<?php
/**
 * Copy diagnostics: our facts in Tools → Site Health → Info.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Admin;

use Performant\ThreeDViewer\Elementor\Registrar;
use Performant\ThreeDViewer\Formats;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Uploads;

/**
 * Adds a "Performant 3D Viewer" section to Site Health → Info, so core's "Copy site info to clipboard"
 * copies what support needs (CORE C8). Nothing personal: no product names, file names or URLs beyond
 * the home URL's scheme and host. The counts run only when Site Health builds its Info tab.
 */
final class SiteHealth {

	/**
	 * The section's key in the debug_information array.
	 */
	const SECTION = 'performant-3d-viewer';

	/**
	 * Hook the section in. Called in the admin only.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Add our section to Site Health's.
	 *
	 * @param mixed $info Site Health's sections (an array, unless another filter broke it).
	 * @return array<string, mixed>
	 */
	public static function add_section( $info ): array {
		$info                  = is_array( $info ) ? $info : array();
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant 3D Viewer', 'performant-3d-viewer' ),
			'fields' => array_merge( self::plugin_fields(), self::count_fields(), self::filter_fields(), self::theme_fields() ),
		);
		return $info;
	}

	/**
	 * Versions, WooCommerce and HPOS, and the site's scheme and host.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function plugin_fields(): array {
		$woocommerce = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
		$hpos        = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		$fields = array(
			'version'      => self::field( __( 'Plugin version', 'performant-3d-viewer' ), PERF3D_VERSION ),
			'model_viewer' => self::field( __( 'Bundled model-viewer version', 'performant-3d-viewer' ), self::model_viewer_version() ),
			'site'         => self::field( __( 'Site', 'performant-3d-viewer' ), self::home_origin() ),
			'woocommerce'  => self::field(
				__( 'WooCommerce', 'performant-3d-viewer' ),
				'' === $woocommerce ? __( 'Not active', 'performant-3d-viewer' ) : $woocommerce,
				'' === $woocommerce ? 'inactive' : null
			),
			'hpos'         => self::yes_no( __( 'HPOS (order tables) on', 'performant-3d-viewer' ), $hpos ),
		);

		// Only where Elementor is installed (SPEC F12): too old a version never gets the widget.
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$ok                  = Registrar::is_supported_version( (string) ELEMENTOR_VERSION );
			$fields['elementor'] = self::field(
				__( 'Elementor widget', 'performant-3d-viewer' ),
				$ok ? __( 'Available', 'performant-3d-viewer' ) : __( 'Not available', 'performant-3d-viewer' ),
				$ok ? 'available' : 'unavailable'
			);
		}
		return $fields;
	}

	/**
	 * Products with models, and model attachments per format. Two queries, run only here.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function count_fields(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Counts for Site Health only, built when its Info tab opens; caching would show stale numbers.
		$products = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND p.post_type = %s",
				ProductModels::META_KEY,
				'product'
			)
		);

		$mimes        = array_values( Formats::MIME_TYPES );
		$placeholders = implode( ', ', array_fill( 0, count( $mimes ), '%s' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The placeholders are built above, one per MIME type.
				"SELECT post_mime_type AS mime, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ( {$placeholders} ) GROUP BY post_mime_type",
				...$mimes
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$per_mime = array();
		foreach ( (array) $rows as $row ) {
			$per_mime[ (string) $row->mime ] = (int) $row->total;
		}

		$fields = array( 'products' => self::field( __( 'Products with 3D models', 'performant-3d-viewer' ), (string) $products ) );
		foreach ( Formats::MIME_TYPES as $ext => $mime ) {
			/* translators: %s: a 3D file format, such as GLB. */
			$fields[ $ext ] = self::field( sprintf( __( '%s models', 'performant-3d-viewer' ), strtoupper( $ext ) ), (string) ( $per_mime[ $mime ] ?? 0 ) );
		}
		return $fields;
	}

	/**
	 * The filtered settings, only when a filter changes them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function filter_fields(): array {
		$fields = array();
		$max    = ProductModels::max( 0 );
		if ( ProductModels::MAX_MODELS !== $max ) {
			$fields['max_models'] = self::field( __( 'Most models per product (perf3d_max_models)', 'performant-3d-viewer' ), (string) $max );
		}
		$capability = Uploads::capability();
		if ( Uploads::default_capability() !== $capability ) {
			$fields['upload_capability'] = self::field( __( 'Capability to upload models (perf3d_upload_capability)', 'performant-3d-viewer' ), $capability );
		}
		return $fields;
	}

	/**
	 * The active theme and the WooCommerce gallery features it declares (SPEC §7 Gallery).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function theme_fields(): array {
		return array(
			'theme'            => self::field( __( 'Active theme', 'performant-3d-viewer' ), (string) wp_get_theme()->get( 'Name' ) ),
			'gallery_slider'   => self::yes_no( __( 'Theme supports wc-product-gallery-slider', 'performant-3d-viewer' ), current_theme_supports( 'wc-product-gallery-slider' ) ),
			'gallery_lightbox' => self::yes_no( __( 'Theme supports wc-product-gallery-lightbox', 'performant-3d-viewer' ), current_theme_supports( 'wc-product-gallery-lightbox' ) ),
		);
	}

	/**
	 * The bundled library's version, from the first line of its VERSION file.
	 */
	private static function model_viewer_version(): string {
		$path  = PERF3D_DIR . '/assets/vendor/model-viewer/VERSION';
		$first = is_readable( $path ) ? (string) strtok( (string) file_get_contents( $path ), "\n" ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return preg_match( '/model-viewer\s+(\S+)/', $first, $match ) ? $match[1] : __( 'Unknown', 'performant-3d-viewer' );
	}

	/**
	 * The home URL's scheme and host (and port), nothing else.
	 */
	private static function home_origin(): string {
		$parts = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$port = empty( $parts['port'] ) ? '' : ':' . $parts['port'];
		return ( $parts['scheme'] ?? 'http' ) . '://' . $parts['host'] . $port;
	}

	/**
	 * A Site Health field. Numbers go in as strings: core's copied text prints an integer 0 as "undefined".
	 *
	 * @param string      $label Shown label.
	 * @param string      $value Shown value.
	 * @param string|null $debug The value in the copied text, when it differs.
	 * @return array<string, mixed>
	 */
	private static function field( string $label, string $value, ?string $debug = null ): array {
		$field = array(
			'label' => $label,
			'value' => $value,
		);
		if ( null !== $debug ) {
			$field['debug'] = $debug;
		}
		return $field;
	}

	/**
	 * A yes/no field; the copied text says true or false whatever the site's language.
	 *
	 * @param string $label Shown label.
	 * @param bool   $yes   The fact.
	 * @return array<string, mixed>
	 */
	private static function yes_no( string $label, bool $yes ): array {
		return self::field( $label, $yes ? __( 'Yes', 'performant-3d-viewer' ) : __( 'No', 'performant-3d-viewer' ), $yes ? 'true' : 'false' );
	}
}
