<?php
/**
 * A model's look settings: background colour, exposure and shadow (SPEC F8).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Cleans the settings stored on a model's entry and turns them into <model-viewer> attributes and a box style.
 * A setting is stored only when it differs from the default, so an entry saved by v0.1 stays as it was.
 */
final class Appearance {

	private const RATIOS = array( '1:1', '4:3', '16:9', '3:4' );

	/**
	 * Cleans the settings; a value that is not valid is dropped (the default is used), never clamped.
	 *
	 * @param array<mixed, mixed> $raw Raw settings: bg, exposure, shadow, env.
	 * @return array{values: array<string, string|float|int>, invalid: list<string>}
	 */
	public static function clean( array $raw ): array {
		$values  = array();
		$invalid = array();

		if ( isset( $raw['bg'] ) && '' !== $raw['bg'] ) {
			$bg = self::colour( $raw['bg'] );
			if ( null === $bg ) {
				$invalid[] = 'bg';
			} elseif ( 'transparent' !== $bg ) {
				$values['bg'] = $bg;
			}
		}

		foreach ( array(
			'exposure' => array( 0.2, 3.0, 1.0 ),
			'shadow'   => array( 0.0, 2.0, 0.0 ),
		) as $key => list( $min, $max, $default ) ) {
			if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] ) {
				continue;
			}
			$number = self::number( $raw[ $key ] );
			if ( null === $number || $number < $min || $number > $max ) {
				$invalid[] = $key;
			} elseif ( $number !== $default ) {
				$values[ $key ] = $number;
			}
		}

		if ( isset( $raw['env'] ) && '' !== $raw['env'] ) {
			$env = self::environment( $raw['env'] );
			if ( null === $env ) {
				$invalid[] = 'env';
			} elseif ( $env > 0 ) {
				$values['env'] = $env;
			}
		}

		$size    = self::clean_size( $raw );
		$values  = array_merge( $values, $size['values'] );
		$invalid = array_merge( $invalid, $size['invalid'] );

		return array(
			'values'  => $values,
			'invalid' => $invalid,
		);
	}

	/**
	 * The box size (F10): a height in px or a ratio, one of the two; a height wins when both are given.
	 *
	 * @param array<mixed, mixed> $raw Raw settings.
	 * @return array{values: array<string, string|int>, invalid: list<string>}
	 */
	private static function clean_size( array $raw ): array {
		$values  = array();
		$invalid = array();

		if ( isset( $raw['height'] ) && '' !== $raw['height'] ) {
			$height = $raw['height'];
			$ok     = is_int( $height ) || ( is_string( $height ) && 1 === preg_match( '/^\d{1,4}$/', $height ) );
			if ( $ok && (int) $height >= 100 && (int) $height <= 2000 ) {
				$values['height'] = (int) $height;
			} else {
				$invalid[] = 'height';
			}
		} elseif ( isset( $raw['ratio'] ) && '' !== $raw['ratio'] ) {
			if ( is_string( $raw['ratio'] ) && in_array( $raw['ratio'], self::RATIOS, true ) ) {
				$values['ratio'] = $raw['ratio'];
			} else {
				$invalid[] = 'ratio';
			}
		}

		return array(
			'values'  => $values,
			'invalid' => $invalid,
		);
	}

	/**
	 * A stored look with an override (shortcode or block) on top: each override that is set and valid wins
	 * over the stored value for its key; an invalid one is ignored. An override equal to the default
	 * ('transparent', exposure 1, shadow 0) removes the stored value.
	 *
	 * @param array<mixed, mixed> $stored       Cleaned stored values.
	 * @param array<mixed, mixed> $raw_override Raw bg, exposure, shadow, env, height, ratio.
	 * @return array<string, string|float|int>
	 */
	public static function merge( array $stored, array $raw_override ): array {
		$cleaned = self::clean( $raw_override );
		$merged  = self::clean( $stored )['values'];
		foreach ( array( 'bg', 'exposure', 'shadow', 'env' ) as $key ) {
			$given = isset( $raw_override[ $key ] ) && '' !== $raw_override[ $key ];
			if ( ! $given || in_array( $key, $cleaned['invalid'], true ) ) {
				continue;
			}
			unset( $merged[ $key ] );
			if ( isset( $cleaned['values'][ $key ] ) ) {
				$merged[ $key ] = $cleaned['values'][ $key ];
			}
		}
		if ( isset( $cleaned['values']['height'] ) || isset( $cleaned['values']['ratio'] ) ) {
			// F10: one of height or ratio, so a valid override replaces both stored values.
			unset( $merged['height'], $merged['ratio'] );
			$merged = array_merge( $merged, array_intersect_key( $cleaned['values'], array_flip( array( 'height', 'ratio' ) ) ) );
		}
		ksort( $merged );
		return $merged;
	}

	/**
	 * The <model-viewer> attributes for cleaned values.
	 *
	 * @param array<mixed, mixed> $values As returned by clean().
	 * @return array<string, string>
	 */
	public static function attributes( array $values ): array {
		$attributes = array();
		if ( isset( $values['exposure'] ) && is_numeric( $values['exposure'] ) ) {
			$attributes['exposure'] = (string) ( 0 + $values['exposure'] );
		}
		if ( isset( $values['shadow'] ) && is_numeric( $values['shadow'] ) ) {
			$attributes['shadow-intensity'] = (string) ( 0 + $values['shadow'] );
		}
		// An image that is gone or no longer allowed is ignored, so F4's neutral lighting stays.
		$env = isset( $values['env'] ) ? self::environment( $values['env'] ) : null;
		$url = $env ? wp_get_attachment_url( $env ) : false;
		if ( $url ) {
			$attributes['environment-image'] = $url;
		}
		return $attributes;
	}

	/**
	 * The style for the viewer box, or ''.
	 *
	 * @param array<mixed, mixed> $values As returned by clean().
	 */
	public static function style( array $values ): string {
		$bg  = isset( $values['bg'] ) ? self::colour( $values['bg'] ) : null;
		$css = array();
		if ( null !== $bg && 'transparent' !== $bg ) {
			$css[] = 'background-color:' . self::long( $bg );
		}
		if ( isset( $values['height'] ) && is_int( $values['height'] ) && $values['height'] >= 100 && $values['height'] <= 2000 ) {
			$css[] = '--perf3d-height:' . $values['height'] . 'px';
		} elseif ( isset( $values['ratio'] ) && in_array( $values['ratio'], self::RATIOS, true ) ) {
			$css[] = 'aspect-ratio:' . str_replace( ':', '/', (string) $values['ratio'] );
		}
		return implode( ';', $css );
	}

	/**
	 * An attachment ID of a JPEG, PNG or WebP image; 0 for "not set"; null for anything else.
	 * HDR and EXR are not allowed: no new upload type is added.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function environment( $value ): ?int {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return null;
		}
		$id = (int) $value;
		if ( 0 === $id ) {
			return 0;
		}
		$allowed = array( 'image/jpeg', 'image/png', 'image/webp' );
		return $id > 0 && wp_attachment_is_image( $id ) && in_array( get_post_mime_type( $id ), $allowed, true ) ? $id : null;
	}

	/**
	 * A lower-cased #rgb, #rrggbb or 'transparent'; null for anything else.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function colour( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = strtolower( trim( $value ) );
		return 'transparent' === $value || 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ? $value : null;
	}

	/**
	 * #rgb as #rrggbb.
	 *
	 * @param string $colour A colour from colour().
	 */
	private static function long( string $colour ): string {
		if ( 4 !== strlen( $colour ) ) {
			return $colour;
		}
		return '#' . $colour[1] . $colour[1] . $colour[2] . $colour[2] . $colour[3] . $colour[3];
	}

	/**
	 * A finite number from a number or numeric string; null otherwise.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function number( $value ): ?float {
		return ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) ) ) && is_finite( (float) $value )
			? (float) $value : null;
	}
}
