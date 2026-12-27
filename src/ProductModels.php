<?php
/**
 * A product's 3D models, their posters and their places among the product's images.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Reads, validates and saves the models attached to a product (one post meta, SPEC §7 Data),
 * and merges them into the gallery order without moving the store's images (SPEC §5.2).
 *
 * Works on any post ID, so it needs no WooCommerce.
 *
 * @phpstan-type Model array{id: int, poster: int, after: int, bg?: string, exposure?: float, shadow?: float, env?: int, height?: int, ratio?: string, screenshot?: false}
 * @phpstan-type Slide array{type: string, id: int, poster?: int, appearance?: array<string, string|float|int>, screenshot?: false}
 */
final class ProductModels {

	/**
	 * Post meta holding the list, in display order.
	 */
	const META_KEY = '_perf3d_models';

	/**
	 * Default for the perf3d_max_models filter.
	 */
	const MAX_MODELS = 10;

	/**
	 * Whether the product has at least one stored entry. Reads only the meta, so it adds no query
	 * when the post's meta is cached; attachments aren't checked (get() does that).
	 *
	 * @param int $product_id Product (post) ID.
	 */
	public static function has( int $product_id ): bool {
		$stored = get_post_meta( $product_id, self::META_KEY, true );
		return is_array( $stored ) && array() !== $stored;
	}

	/**
	 * The product's models, leaving out entries whose attachment is gone or not a model format.
	 * Never writes: a deleted attachment stays in the meta until the list is next saved.
	 *
	 * @param int $product_id Product (post) ID.
	 * @return list<Model>
	 */
	public static function get( int $product_id ): array {
		$stored = get_post_meta( $product_id, self::META_KEY, true );
		return is_array( $stored ) ? self::validate( $stored ) : array();
	}

	/**
	 * As get(), but an environment image that is gone or no longer allowed is kept in `env`, so the box can
	 * say it is missing (SPEC F9). Never use it to render the front end.
	 *
	 * @param int $product_id Product (post) ID.
	 * @return list<Model>
	 */
	public static function get_for_editing( int $product_id ): array {
		$stored = get_post_meta( $product_id, self::META_KEY, true );
		return is_array( $stored ) ? self::validate( $stored, true ) : array();
	}

	/**
	 * Sanitise and save the list; an empty result deletes the meta.
	 *
	 * @param int                 $product_id Product (post) ID.
	 * @param array<mixed, mixed> $models     Entries with id, poster and after, in display order.
	 * @return list<Model> What was saved.
	 */
	public static function set( int $product_id, array $models ): array {
		// Meta needs a real post; WordPress's own functions reject IDs below 1.
		if ( $product_id < 1 ) {
			return array();
		}

		$clean = array_slice( self::validate( $models ), 0, self::max( $product_id ) );

		if ( array() === $clean ) {
			delete_post_meta( $product_id, self::META_KEY );
		} else {
			update_post_meta( $product_id, self::META_KEY, $clean );
		}
		return $clean;
	}

	/**
	 * The most models the product can have.
	 *
	 * @param int $product_id Product (post) ID.
	 */
	public static function max( int $product_id ): int {
		/**
		 * The most models one product can have.
		 *
		 * @param int $max        Default 10.
		 * @param int $product_id Product (post) ID.
		 */
		return max( 0, (int) apply_filters( 'perf3d_max_models', self::MAX_MODELS, $product_id ) );
	}

	/**
	 * The images and models in display order. Images keep their order; each model goes after
	 * `after` images (past the end means last), and models at the same place keep their list order.
	 *
	 * @param array<int|string> $image_ids Main image, then gallery images.
	 * @param array             $models    As returned by get().
	 * @phpstan-param list<Model> $models
	 * @return list<Slide>
	 */
	public static function slides( array $image_ids, array $models ): array {
		$image_ids = array_values( $image_ids );
		$count     = count( $image_ids );

		$at = array_fill( 0, $count + 1, array() );
		foreach ( $models as $model ) {
			$slide = array(
				'type'   => 'model',
				'id'     => (int) $model['id'],
				'poster' => (int) $model['poster'],
			);

			$look = self::appearance( $model );
			if ( array() !== $look ) {
				$slide['appearance'] = $look;
			}
			if ( ! self::shows_screenshot( $model ) ) {
				$slide['screenshot'] = false;
			}
			$at[ min( max( 0, (int) $model['after'] ), $count ) ][] = $slide;
		}

		$slides = array();
		foreach ( $at as $position => $placed ) {
			array_push( $slides, ...$placed );
			if ( $position < $count ) {
				$slides[] = array(
					'type' => 'image',
					'id'   => (int) $image_ids[ $position ],
				);
			}
		}
		return $slides;
	}

	/**
	 * The entry's appearance settings (bg, exposure, shadow, env), if it has any.
	 *
	 * @param array<mixed, mixed> $model An entry from get().
	 * @return array<string, string|float|int>
	 */
	public static function appearance( array $model ): array {
		return Appearance::clean( $model )['values'];
	}

	/**
	 * Whether the entry shows the "Screenshot" button (on unless stored false).
	 *
	 * @param array<mixed, mixed> $model An entry from get().
	 */
	public static function shows_screenshot( array $model ): bool {
		return false !== ( $model['screenshot'] ?? true );
	}

	/**
	 * Well-formed entries whose attachment is a model; a poster that isn't an image becomes 0.
	 *
	 * @param array<mixed, mixed> $entries       Raw entries.
	 * @param bool                $keep_gone_env Keep a stored `env` that no longer validates (for the box).
	 * @return list<Model>
	 */
	private static function validate( array $entries, bool $keep_gone_env = false ): array {
		$models = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$id = self::to_int( $entry['id'] ?? 0 );
			if ( ! self::is_model( $id ) ) {
				continue;
			}
			$poster = self::to_int( $entry['poster'] ?? 0 );
			$model  = array(
				'id'     => $id,
				'poster' => self::is_image( $poster ) ? $poster : 0,
				'after'  => max( 0, self::to_int( $entry['after'] ?? 0 ) ),
			);

			// Only the keys that are set, so an entry saved by v0.1 keeps its shape.
			$look = Appearance::clean( $entry )['values'];
			if ( isset( $look['bg'] ) ) {
				$model['bg'] = (string) $look['bg'];
			}
			if ( isset( $look['exposure'] ) ) {
				$model['exposure'] = (float) $look['exposure'];
			}
			if ( isset( $look['shadow'] ) ) {
				$model['shadow'] = (float) $look['shadow'];
			}
			if ( isset( $look['height'] ) ) {
				$model['height'] = (int) $look['height'];
			} elseif ( isset( $look['ratio'] ) ) {
				$model['ratio'] = (string) $look['ratio'];
			}
			if ( isset( $look['env'] ) ) {
				$model['env'] = (int) $look['env'];
			} elseif ( $keep_gone_env && isset( $entry['env'] ) && is_int( $entry['env'] ) && $entry['env'] > 0 ) {
				$model['env'] = $entry['env'];
			}
			// Stored only when turned off; absent means on, so an entry saved by v0.1 keeps its shape (F11).
			if ( isset( $entry['screenshot'] ) && ( false === $entry['screenshot'] || 0 === $entry['screenshot'] || '0' === $entry['screenshot'] ) ) {
				$model['screenshot'] = false;
			}
			$models[] = $model;
		}
		return $models;
	}

	/**
	 * Whether the ID is an attachment with one of our model MIME types.
	 *
	 * @param int $id Attachment ID.
	 */
	private static function is_model( int $id ): bool {
		// Guard 0 and below: get_post( 0 ) falls back to the global post.
		return $id > 0
			&& 'attachment' === get_post_type( $id )
			&& in_array( get_post_mime_type( $id ), Formats::MIME_TYPES, true );
	}

	/**
	 * Whether the ID is an image attachment.
	 *
	 * @param int $id Attachment ID.
	 */
	private static function is_image( int $id ): bool {
		return $id > 0 && wp_attachment_is_image( $id );
	}

	/**
	 * An integer from an int or numeric string; anything else is 0.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function to_int( $value ): int {
		return is_int( $value ) || ( is_string( $value ) && is_numeric( $value ) ) ? (int) $value : 0;
	}
}
