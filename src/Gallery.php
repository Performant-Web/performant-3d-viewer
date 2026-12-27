<?php
/**
 * Model slides in WooCommerce's product gallery.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Adds one slide per model to WooCommerce's own gallery markup, between the store's images at the
 * places ProductModels gives (SPEC F2, §7 Gallery). The images' HTML passes through unchanged and
 * keeps its order (SPEC §5.2); nothing is added on a page without models (SPEC §5.1).
 *
 * WooCommerce runs FILTER once per gallery image, main image first, then fires the thumbnails action.
 * Slides go in front of the image they precede; any not printed by then (models after the last image,
 * images WooCommerce didn't show) follow at the end of the thumbnails action.
 *
 * @phpstan-import-type Slide from ProductModels
 */
final class Gallery {

	public const FILTER = 'woocommerce_single_product_image_thumbnail_html';

	/**
	 * The action WooCommerce's product-image.php fires after the main image; the other images print at 20.
	 */
	private const THUMBNAILS_ACTION = 'woocommerce_product_thumbnails';

	/**
	 * Size of the full-size placeholder in the lightbox, matching the SVG's viewBox.
	 */
	private const PLACEHOLDER_SIZE = 1024;

	/**
	 * The product (post) ID.
	 *
	 * @var int
	 */
	private int $product_id;

	/**
	 * Image IDs in order, and per image the model slides that go before it; filled on the first image.
	 *
	 * @var array<int, int>|null
	 */
	private ?array $images = null;

	/**
	 * Model slides keyed by the index of the image they precede; count( images ) means after the last.
	 *
	 * @var array<int, list<Slide>>
	 */
	private array $before = array();

	/**
	 * How many of the images WooCommerce has printed so far.
	 *
	 * @var int
	 */
	private int $printed = 0;

	/**
	 * Hooked on wp: add the gallery hooks on a single product page whose product has models, and nowhere else.
	 */
	public static function register(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		self::for_product( get_queried_object_id() );
	}

	/**
	 * Add the gallery hooks for one product, if it has models.
	 *
	 * @param int $product_id Product (post) ID.
	 */
	public static function for_product( int $product_id ): void {
		if ( $product_id <= 0 || ! ProductModels::has( $product_id ) ) {
			return;
		}
		$gallery = new self( $product_id );
		add_filter( self::FILTER, array( $gallery, 'filter_image' ), 10, 2 );
		add_action( self::THUMBNAILS_ACTION, array( $gallery, 'print_remaining' ), 100 );
	}

	/**
	 * Gallery for one product.
	 *
	 * @param int $product_id Product (post) ID.
	 */
	private function __construct( int $product_id ) {
		$this->product_id = $product_id;
	}

	/**
	 * Filter callback: one image's HTML, unchanged, with the model slides that go before it, and after it when it is the last.
	 *
	 * @param string|mixed $html          The image's HTML.
	 * @param int|mixed    $attachment_id The image's attachment ID (the main image's, or 0, for the placeholder).
	 * @return string|mixed
	 */
	public function filter_image( $html, $attachment_id ) {
		if ( ! is_string( $html ) || ! $this->is_our_product() ) {
			return $html;
		}
		$this->prepare();

		$index = $this->printed;
		if ( ! isset( $this->images[ $index ] ) || (int) $attachment_id !== $this->images[ $index ] ) {
			return $html;
		}
		++$this->printed;

		$out = $this->take( $index ) . $html;
		if ( count( $this->images ) === $this->printed ) {
			$out .= $this->take( $this->printed );
		}
		return $out;
	}

	/**
	 * Action callback, after WooCommerce's own thumbnails: the slides not printed yet, in order.
	 */
	public function print_remaining(): void {
		if ( null === $this->images ) {
			return; // The gallery didn't run FILTER for this product, so it isn't WooCommerce's markup.
		}
		ksort( $this->before );
		foreach ( array_keys( $this->before ) as $index ) {
			echo $this->take( $index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in slide().
		}
	}

	/**
	 * Read the images and models once, and group the model slides by the image they precede.
	 */
	private function prepare(): void {
		if ( null !== $this->images ) {
			return;
		}
		$this->images = $this->image_ids();

		$index = 0;
		foreach ( ProductModels::slides( $this->images, ProductModels::get( $this->product_id ) ) as $slide ) {
			if ( 'image' === $slide['type'] ) {
				++$index;
			} else {
				$this->before[ $index ][] = $slide;
			}
		}
	}

	/**
	 * The main image and the gallery images, as WooCommerce shows them: the gallery only with a main image.
	 *
	 * @return list<int>
	 */
	private function image_ids(): array {
		$main = (int) get_post_thumbnail_id( $this->product_id );
		if ( $main <= 0 ) {
			return array();
		}
		$gallery = array_map( 'intval', explode( ',', (string) get_post_meta( $this->product_id, '_product_image_gallery', true ) ) );
		$gallery = array_filter( $gallery, static fn ( int $id ): bool => $id > 0 && wp_attachment_is_image( $id ) );
		return array_merge( array( $main ), array_values( $gallery ) );
	}

	/**
	 * The markup of the slides before an image, once: they are forgotten as they print.
	 *
	 * @param int $index Image index; count( images ) for after the last.
	 */
	private function take( int $index ): string {
		$slides = $this->before[ $index ] ?? array();
		unset( $this->before[ $index ] );

		$out = '';
		foreach ( $slides as $slide ) {
			$out .= $this->slide( $slide['id'], $slide['poster'] ?? 0, 0 === $index, $slide['appearance'] ?? array(), false !== ( $slide['screenshot'] ?? true ) );
		}
		return $out;
	}

	/**
	 * One model slide: the attributes FlexSlider reads for the thumbnail, around the viewer, and the words
	 * of full screen's "Previous" and "Next" (fullscreen.js walks the gallery's slides with them, #16).
	 *
	 * @param int                             $model_id  Model attachment ID.
	 * @param int                             $poster_id Poster attachment ID, or 0.
	 * @param bool                            $first     Whether the slide may be the first one shown (its poster then loads eagerly).
	 * @param array<string, string|float|int> $look      Cleaned appearance values.
	 * @param bool                            $screenshot Whether the slide's viewer has the "Screenshot" button.
	 * @return string The slide, or '' when the viewer can't show the model.
	 */
	private function slide( int $model_id, int $poster_id, bool $first, array $look = array(), bool $screenshot = true ): string {
		$alt = get_the_title( $model_id );
		// The slide keeps the gallery's own box (F10); the gallery's images are never resized.
		unset( $look['height'], $look['ratio'] );
		$viewer = Viewer::render(
			$model_id,
			array(
				'alt'         => $alt,
				'poster_html' => $this->poster( $poster_id, $alt, $first ),
				'appearance'  => $look,
				'screenshot'  => $screenshot,
			)
		);
		if ( '' === $viewer ) {
			return '';
		}
		return sprintf(
			'<div data-thumb="%1$s" data-thumb-alt="%2$s" class="woocommerce-product-gallery__image perf3d-slide" data-perf3d-previous="%4$s" data-perf3d-next="%5$s">%3$s</div>',
			esc_url( $this->thumb_url( $poster_id ) ),
			esc_attr( $alt ),
			$viewer,
			esc_attr__( 'Previous', 'performant-3d-viewer' ),
			esc_attr__( 'Next', 'performant-3d-viewer' )
		);
	}

	/**
	 * The poster as WooCommerce's gallery images are: an <img> with the attributes its zoom and
	 * lightbox read, so PhotoSwipe counts this slide and the slide indexes stay right.
	 *
	 * @param int    $poster_id Poster attachment ID, or 0 for the bundled placeholder.
	 * @param string $alt       Alternative text.
	 * @param bool   $first     Whether the slide may be the first one shown.
	 */
	private function poster( int $poster_id, string $alt, bool $first ): string {
		$full = $poster_id > 0 ? wp_get_attachment_image_src( $poster_id, 'full' ) : false;
		if ( false === $full ) {
			$url = self::placeholder_url();
			return sprintf(
				'<img src="%1$s" class="perf3d-viewer__poster" alt="%2$s" data-caption="" data-src="%1$s" data-large_image="%1$s" data-large_image_width="%3$d" data-large_image_height="%3$d" width="%3$d" height="%3$d" decoding="async"%4$s />',
				esc_url( $url ),
				esc_attr( $alt ),
				self::PLACEHOLDER_SIZE,
				$first ? '' : ' loading="lazy"'
			);
		}

		/** This filter is documented in WooCommerce's wc_get_gallery_image_html(). */
		$size = (string) apply_filters( 'woocommerce_gallery_image_size', 'woocommerce_single' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, so the poster matches the images.
		return wp_get_attachment_image(
			$poster_id,
			$size,
			false,
			array(
				'class'                   => 'perf3d-viewer__poster',
				'alt'                     => $alt,
				'data-caption'            => '',
				'data-src'                => esc_url( $full[0] ),
				'data-large_image'        => esc_url( $full[0] ),
				'data-large_image_width'  => (string) $full[1],
				'data-large_image_height' => (string) $full[2],
				'loading'                 => $first ? false : 'lazy',
			)
		);
	}

	/**
	 * The thumbnail under the gallery: the poster at WooCommerce's thumbnail size, or the placeholder.
	 *
	 * @param int $poster_id Poster attachment ID, or 0.
	 */
	private function thumb_url( int $poster_id ): string {
		$thumb = $poster_id > 0 ? wp_get_attachment_image_src( $poster_id, 'woocommerce_gallery_thumbnail' ) : false;
		return false === $thumb ? self::placeholder_url() : $thumb[0];
	}

	/**
	 * The bundled image for a model without a poster.
	 */
	private static function placeholder_url(): string {
		return plugins_url( 'assets/img/model-placeholder.svg', PERF3D_FILE );
	}

	/**
	 * Whether the gallery being printed is this product's (another product's gallery could print on the same page).
	 */
	private function is_our_product(): bool {
		$product = $GLOBALS['product'] ?? null;
		return ! is_object( $product ) || ! method_exists( $product, 'get_id' ) || $product->get_id() === $this->product_id;
	}
}
