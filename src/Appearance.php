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

	/**
	 * Cleans the settings; a value that is not valid is dropped (the default is used), never clamped.
	 *
	 * @param array<mixed, mixed> $raw Raw settings: bg, exposure, shadow.
	 * @return array{values: array<string, string|float>, invalid: list<string>}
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

		return array(
			'values'  => $values,
			'invalid' => $invalid,
		);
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
		return $attributes;
	}

	/**
	 * The style for the viewer box, or ''.
	 *
	 * @param array<mixed, mixed> $values As returned by clean().
	 */
	public static function style( array $values ): string {
		$bg = isset( $values['bg'] ) ? self::colour( $values['bg'] ) : null;
		return null === $bg || 'transparent' === $bg ? '' : 'background-color:' . self::long( $bg );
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
