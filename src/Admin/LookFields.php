<?php
/**
 * The "Look" fields of a row in the "3D models" box (SPEC F8, F9).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Admin;

use Performant\ThreeDViewer\Appearance;
use Performant\ThreeDViewer\ProductModels;

/**
 * Prints a row's background colour, exposure, shadow and environment image fields, and reads back which
 * fields the last save did not keep.
 *
 * @phpstan-import-type Model from ProductModels
 */
final class LookFields {

	/**
	 * Invalid fields found by the save in this request, as `<attachment id>:<field>`.
	 *
	 * @var list<string>
	 */
	private static array $invalid = array();

	/**
	 * Forget what an earlier save in this request found.
	 */
	public static function reset_invalid(): void {
		self::$invalid = array();
	}

	/**
	 * Remember which fields the save did not keep, for the redirect.
	 *
	 * @param array $posted The posted rows.
	 * @param array $saved  The models the save kept.
	 * @phpstan-param array<mixed> $posted
	 * @phpstan-param list<Model> $saved
	 */
	public static function remember_invalid( array $posted, array $saved ): void {
		self::$invalid = self::invalid_fields( $posted, $saved );
	}

	/**
	 * The row's "Look" fields, closed unless one was not saved or the environment image is gone.
	 *
	 * @param string $field   The row's field name prefix.
	 * @param array  $model   The model.
	 * @param array  $invalid Names of the fields the last save did not keep.
	 * @phpstan-param Model $model
	 * @phpstan-param list<string> $invalid
	 */
	public static function render( string $field, array $model, array $invalid ): void {
		$labels  = self::labels();
		$env     = $model['env'] ?? 0;
		$missing = $env > 0 && null === self::env_image( $env );
		$inputs  = array(
			'bg'       => array( 'type' => 'text' ),
			'exposure' => array(
				'type'        => 'number',
				'min'         => '0.2',
				'max'         => '3',
				'step'        => '0.1',
				'placeholder' => '1',
			),
			'shadow'   => array(
				'type'        => 'number',
				'min'         => '0',
				'max'         => '2',
				'step'        => '0.1',
				'placeholder' => '0',
			),
		);

		echo '<details class="perf3d-model__look"' . ( $invalid || $missing ? ' open' : '' ) . '><summary>' . esc_html__( 'Look', 'performant-3d-viewer' ) . '</summary>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Look', 'performant-3d-viewer' ) . '</legend>';
		foreach ( $inputs as $key => $attributes ) {
			$html = '';
			foreach ( $attributes as $name => $value ) {
				$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
			printf(
				'<p><label>%1$s <input class="perf3d-model__field perf3d-model__%2$s" data-field="%2$s" name="%3$s" value="%4$s"%5$s%6$s></label>%7$s</p>',
				esc_html( $labels[ $key ] ),
				esc_attr( $key ),
				esc_attr( $field . '[' . $key . ']' ),
				esc_attr( isset( $model[ $key ] ) ? (string) $model[ $key ] : '' ),
				$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from escaped values.
				in_array( $key, $invalid, true ) ? ' aria-invalid="true"' : '',
				'bg' === $key ? '<span class="description">' . esc_html__( 'Empty: transparent.', 'performant-3d-viewer' ) . '</span>' : ''
			);
		}
		self::size( $field, $model, $invalid );
		self::environment( $field, $env );
		self::screenshot( $field, $model );
		echo '<span class="perf3d-model__invalid" aria-live="polite">';
		foreach ( $invalid as $key ) {
			/* translators: %s: the name of a field, e.g. Exposure. */
			echo esc_html( sprintf( __( 'Not saved: %s was not valid.', 'performant-3d-viewer' ), $labels[ $key ] ) ) . ' ';
		}
		if ( $missing ) {
			echo '<span class="perf3d-model__env-missing">' . esc_html__( 'The environment image is missing.', 'performant-3d-viewer' ) . ' <button type="button" class="button-link button-link-delete perf3d-model__env-remove">' . esc_html__( 'Remove', 'performant-3d-viewer' ) . '</button></span>';
		}
		echo '</span></fieldset></details>';
	}

	/**
	 * The box size (F10): "Default", "Height" or a ratio. The select only chooses; the posted values are the
	 * height field and a hidden ratio, and the one not chosen is posted empty (admin-product.js keeps them so).
	 *
	 * @param string $field   The row's field name prefix.
	 * @param array  $model   The model.
	 * @param array  $invalid Names of the fields the last save did not keep.
	 * @phpstan-param Model $model
	 * @phpstan-param list<string> $invalid
	 */
	private static function size( string $field, array $model, array $invalid ): void {
		$height  = $model['height'] ?? 0;
		$ratio   = $model['ratio'] ?? '';
		$choices = array(
			''       => __( 'Default', 'performant-3d-viewer' ),
			'height' => __( 'Height', 'performant-3d-viewer' ),
		);
		foreach ( array( '1:1', '4:3', '16:9', '3:4' ) as $option ) {
			$choices[ $option ] = $option;
		}
		$chosen = $height > 0 ? 'height' : $ratio;
		$id     = 'perf3d-size-' . md5( $field );

		echo '<p class="perf3d-model__size-row"><label>' . esc_html__( 'Size', 'performant-3d-viewer' ) . ' <select class="perf3d-model__size" aria-describedby="' . esc_attr( $id ) . '"' . ( in_array( 'ratio', $invalid, true ) ? ' aria-invalid="true"' : '' ) . '>';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $chosen, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label class="perf3d-model__height-label"' . ( 'height' === $chosen ? '' : ' hidden' ) . '>' . esc_html__( 'Height (px)', 'performant-3d-viewer' ) . ' ';
		echo '<input type="number" class="perf3d-model__field perf3d-model__height" data-field="height" min="100" max="2000" step="1" name="' . esc_attr( $field . '[height]' ) . '" value="' . esc_attr( $height > 0 ? (string) $height : '' ) . '" aria-describedby="' . esc_attr( $id ) . '"' . ( in_array( 'height', $invalid, true ) ? ' aria-invalid="true"' : '' ) . '></label>';
		echo '<input type="hidden" class="perf3d-model__ratio" data-field="ratio" name="' . esc_attr( $field . '[ratio]' ) . '" value="' . esc_attr( $ratio ) . '">';
		echo '<span class="description" id="' . esc_attr( $id ) . '">' . esc_html__( "Used by the shortcode and the block. In the product gallery the gallery's size is kept.", 'performant-3d-viewer' ) . '</span></p>';
	}

	/**
	 * "Show the screenshot button" (F11): a hidden 0 before the checkbox, so an unticked box posts 0.
	 *
	 * @param string $field The row's field name prefix.
	 * @param array  $model The model.
	 * @phpstan-param Model $model
	 */
	private static function screenshot( string $field, array $model ): void {
		$name = esc_attr( $field . '[screenshot]' );
		echo '<p class="perf3d-model__screenshot-row"><input type="hidden" data-field="screenshot" name="' . $name . '" value="0">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		echo '<label><input type="checkbox" class="perf3d-model__screenshot" data-field="screenshot" name="' . $name . '" value="1"' . checked( ProductModels::shows_screenshot( $model ), true, false ) . '> ' . esc_html__( 'Show the screenshot button', 'performant-3d-viewer' ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * The environment image: thumbnail and file name, "Choose image" and "Remove", the hidden ID and the size note.
	 *
	 * @param string $field   The row's field name prefix.
	 * @param int    $env     The stored attachment ID, 0 for none.
	 */
	private static function environment( string $field, int $env ): void {
		$image = self::env_image( $env );
		$label = esc_html__( 'Environment image', 'performant-3d-viewer' );
		echo '<p class="perf3d-model__env"><span class="perf3d-model__env-label" id="' . esc_attr( 'perf3d-env-' . md5( $field ) ) . '">' . $label . '</span> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		echo '<span class="perf3d-model__env-thumb">' . ( $image ? $image['thumb'] : '' ) . '</span> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
		echo '<span class="perf3d-model__env-name">' . esc_html( $image ? $image['name'] : '' ) . '</span> ';
		printf(
			'<button type="button" class="button perf3d-model__env-choose" aria-describedby="%1$s">%2$s</button> <button type="button" class="button-link button-link-delete perf3d-model__env-clear"%3$s aria-describedby="%1$s">%4$s</button>',
			esc_attr( 'perf3d-env-' . md5( $field ) ),
			esc_html__( 'Choose image', 'performant-3d-viewer' ),
			$image ? '' : ' hidden',
			esc_html__( 'Remove', 'performant-3d-viewer' )
		);
		echo '<input type="hidden" class="perf3d-model__env-id" data-field="env" name="' . esc_attr( $field . '[env]' ) . '" value="' . esc_attr( $env > 0 ? (string) $env : '' ) . '">';
		echo '<span class="description">' . esc_html__( 'Keep it under 1 MB: it loads when a visitor opens the 3D view.', 'performant-3d-viewer' ) . '</span></p>';
	}

	/**
	 * The stored image's thumbnail and file name, or null when it is gone or no longer a JPEG, PNG or WebP image.
	 *
	 * @param int $id Attachment ID.
	 * @return array{thumb: string, name: string}|null
	 */
	private static function env_image( int $id ): ?array {
		if ( $id <= 0 || ! isset( Appearance::clean( array( 'env' => $id ) )['values']['env'] ) ) {
			return null;
		}
		return array(
			'thumb' => wp_get_attachment_image( $id, 'thumbnail', false, array( 'alt' => '' ) ),
			'name'  => wp_basename( (string) get_attached_file( $id ) ),
		);
	}

	/**
	 * The look fields' labels, by field name.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'bg'       => __( 'Background colour', 'performant-3d-viewer' ),
			'exposure' => __( 'Exposure', 'performant-3d-viewer' ),
			'shadow'   => __( 'Shadow intensity', 'performant-3d-viewer' ),
			'env'      => __( 'Environment image', 'performant-3d-viewer' ),
			'height'   => __( 'Height', 'performant-3d-viewer' ),
			'ratio'    => __( 'Size', 'performant-3d-viewer' ),
		);
	}

	/**
	 * The fields the last save did not keep, by attachment ID, from the redirect's query argument. Only IDs that
	 * are numbers and fields on our list are kept, so nothing from the URL is printed.
	 *
	 * @return array<int, list<string>>
	 */
	public static function invalid_from_query(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only names from our own list are used.
		$raw = isset( $_GET[ ProductPanel::ARG_INVALID ] ) && is_string( $_GET[ ProductPanel::ARG_INVALID ] ) ? sanitize_text_field( wp_unslash( $_GET[ ProductPanel::ARG_INVALID ] ) ) : '';
		$out = array();
		foreach ( explode( ',', $raw ) as $pair ) {
			$parts = explode( ':', $pair );
			if ( 2 === count( $parts ) && ctype_digit( $parts[0] ) && isset( self::labels()[ $parts[1] ] ) ) {
				$out[ (int) $parts[0] ][] = $parts[1];
			}
		}
		return $out;
	}

	/**
	 * The fields of the models the save kept that it did not keep, as `<attachment id>:<field>`. Keyed by
	 * attachment, not by position, so a row ProductModels::set() dropped never moves its message to another model.
	 *
	 * @param array $posted The posted rows.
	 * @param array $saved  The models the save kept.
	 * @phpstan-param array<mixed> $posted
	 * @phpstan-param list<Model> $saved
	 * @return list<string>
	 */
	private static function invalid_fields( array $posted, array $saved ): array {
		$kept = array_column( $saved, 'id' );
		$out  = array();
		foreach ( $posted as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$id = absint( $entry['id'] ?? 0 );
			if ( ! in_array( $id, $kept, true ) ) {
				continue;
			}
			foreach ( Appearance::clean( $entry )['invalid'] as $field ) {
				$out[] = $id . ':' . $field;
			}
		}
		return $out;
	}

	/**
	 * Tell the screen after a save which fields were not saved. Nothing is stored: the redirect carries it.
	 *
	 * @param string $location The URL WordPress redirects to.
	 */
	public static function add_invalid_to_redirect( string $location ): string {
		return array() === self::$invalid ? $location : add_query_arg( ProductPanel::ARG_INVALID, implode( ',', self::$invalid ), $location );
	}
}
