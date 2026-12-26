<?php
/**
 * The "3D models" box on the classic product edit screen.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Admin;

use Performant\ThreeDViewer\Appearance;
use Performant\ThreeDViewer\Formats;
use Performant\ThreeDViewer\ObjAttachments;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\StlAttachments;
use WP_Post;

/**
 * Lets the store owner add models from the media library, give each a poster and a place among the
 * product's images, and remove them (SPEC F1). Saves through ProductModels with the product.
 *
 * @phpstan-import-type Model from ProductModels
 */
final class ProductPanel {

	public const SCRIPT = 'perf3d-admin-product';
	public const STYLE  = 'perf3d-admin-product';

	/**
	 * A hidden field that says the box was on the form, so a save from anywhere else never clears the list.
	 */
	public const FIELD_PRESENT = 'perf3d_models_present';

	/**
	 * The AJAX action (and nonce action) that converts an STL to a GLB again.
	 */
	public const CONVERT_ACTION = 'perf3d_convert_stl';

	/**
	 * The query argument that carries the invalid fields to the screen after a save, as `<attachment id>:<field>,…`.
	 */
	public const ARG_INVALID = 'perf3d_invalid';

	/**
	 * Invalid fields found by the save in this request, as `<attachment id>:<field>`.
	 *
	 * @var list<string>
	 */
	private static array $invalid = array();

	/**
	 * Hook into the admin. Plugin::boot() calls this only when is_admin().
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_product', array( self::class, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'woocommerce_process_product_meta', array( self::class, 'save' ) );
		add_filter( 'redirect_post_location', array( self::class, 'add_invalid_to_redirect' ) );
		add_action( 'wp_ajax_' . self::CONVERT_ACTION, array( self::class, 'ajax_convert' ) );
	}

	/**
	 * The box, in the side column under "Product gallery".
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'perf3d_models',
			__( '3D models', 'performant-3d-viewer' ),
			array( self::class, 'render' ),
			'product',
			'side',
			'low'
		);
	}

	/**
	 * Print the box: the saved models, a row template for the script, the add button and the help text.
	 *
	 * @param WP_Post $post The product.
	 */
	public static function render( WP_Post $post ): void {
		$models = ProductModels::get( $post->ID );
		$images = self::image_count( $post->ID );
		$max    = ProductModels::max( $post->ID );

		$invalid = self::invalid_from_query();

		echo '<div class="perf3d-panel" data-max="' . esc_attr( (string) $max ) . '" data-images="' . esc_attr( (string) $images ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::FIELD_PRESENT ) . '" value="1">';
		echo '<ul class="perf3d-panel__list">';
		foreach ( $models as $index => $model ) {
			$fields = $invalid[ $model['id'] ] ?? array();
			// Only the first row for an attachment shows the message, so a duplicate row never repeats it.
			unset( $invalid[ $model['id'] ] );
			self::row( $index, $model, $images, $fields );
		}
		echo '</ul><template class="perf3d-panel__template">';
		self::row(
			0,
			array(
				'id'     => 0,
				'poster' => 0,
				'after'  => $images,
			),
			$images
		);
		echo '</template>';

		$full = count( $models ) >= $max;
		printf(
			'<p><button type="button" class="button perf3d-panel__add"%1$s>%2$s</button></p>',
			disabled( $full, true, false ),
			esc_html( $full ? self::limit_text( $max ) : __( 'Add 3D model', 'performant-3d-viewer' ) )
		);
		echo '<p class="description">' . esc_html__( 'Models appear in the product gallery next to your images. The poster image shows until a shopper opens the 3D view.', 'performant-3d-viewer' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Save the posted list with the product. WooCommerce has checked its nonce and edit_post before this hook.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function save( int $product_id ): void {
		self::$invalid = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified woocommerce_meta_nonce before woocommerce_process_product_meta.
		if ( ! isset( $_POST[ self::FIELD_PRESENT ] ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ProductModels::set() keeps integers only.
		$posted = isset( $_POST['perf3d_models'] ) ? wp_unslash( $_POST['perf3d_models'] ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$posted = is_array( $posted ) ? $posted : array();

		self::$invalid = self::invalid_fields( $posted, ProductModels::set( $product_id, $posted ) );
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
		return array() === self::$invalid ? $location : add_query_arg( self::ARG_INVALID, implode( ',', self::$invalid ), $location );
	}

	/**
	 * The "Convert again" / "Prepare for 3D view" request: convert, then send the row's new status.
	 */
	public static function ajax_convert(): void {
		if ( ! self::convert_posted() ) {
			wp_send_json_error( null, 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- convert_posted() checked the nonce.
		$id = isset( $_POST['attachment'] ) ? absint( $_POST['attachment'] ) : 0;
		wp_send_json_success( array( 'error' => self::convert_status( $id )['error'] ) );
	}

	/**
	 * Convert the posted STL or OBJ again, if the nonce and the user's capability allow it.
	 *
	 * @return bool Whether it ran.
	 */
	public static function convert_posted(): bool {
		$nonce = isset( $_POST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ajax_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::CONVERT_ACTION ) || ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return false;
		}
		$id   = isset( $_POST['attachment'] ) ? absint( $_POST['attachment'] ) : 0;
		$file = get_attached_file( $id );
		$mime = get_post_mime_type( $id );
		if ( ! in_array( $mime, array( Formats::MIME_TYPES['stl'], Formats::MIME_TYPES['obj'] ), true ) || ! is_string( $file ) || ! is_file( $file ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// Generating the metadata runs StlAttachments::convert() or ObjAttachments::convert(), which replaces any earlier GLB.
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		return true;
	}

	/**
	 * Enqueue the script, the stylesheet and the media frame on the product edit screen only.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'product' !== $screen->id ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( self::STYLE, plugins_url( 'assets/css/admin-product.css', PERF3D_FILE ), array( 'wp-color-picker' ), PERF3D_VERSION );
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/js/admin-product.js', PERF3D_FILE ), array( 'media-views', 'wp-a11y', 'wp-color-picker' ), PERF3D_VERSION, true );

		$post_id = (int) get_the_ID();
		$max     = ProductModels::max( $post_id );
		$strings = array(
			'mimeTypes'     => array_values( Formats::MIME_TYPES ),
			'max'           => $max,
			'limit'         => self::limit_text( $max ),
			'add'           => __( 'Add 3D model', 'performant-3d-viewer' ),
			'modelFrame'    => __( 'Add 3D models', 'performant-3d-viewer' ),
			'modelButton'   => __( 'Add to product', 'performant-3d-viewer' ),
			'posterFrame'   => __( 'Choose poster', 'performant-3d-viewer' ),
			'posterButton'  => __( 'Use as poster', 'performant-3d-viewer' ),
			'choosePoster'  => __( 'Choose poster', 'performant-3d-viewer' ),
			'changePoster'  => __( 'Change poster', 'performant-3d-viewer' ),
			'first'         => __( 'First', 'performant-3d-viewer' ),
			/* translators: %d: the number of the product image the model comes after. */
			'after'         => __( 'After image %d', 'performant-3d-viewer' ),
			'added'         => __( 'Model added.', 'performant-3d-viewer' ),
			'removed'       => __( 'Model removed.', 'performant-3d-viewer' ),
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'convertNonce'  => wp_create_nonce( self::CONVERT_ACTION ),
			'converting'    => __( 'Preparing the 3D view…', 'performant-3d-viewer' ),
			'converted'     => __( 'Ready for the 3D view.', 'performant-3d-viewer' ),
			'convertAgain'  => __( 'Convert again', 'performant-3d-viewer' ),
			'convertFailed' => __( 'Could not convert the file. Reload the page and try again.', 'performant-3d-viewer' ),
		);
		wp_add_inline_script( self::SCRIPT, 'var perf3dProductPanel = ' . wp_json_encode( $strings ) . ';', 'before' );
	}

	/**
	 * One model's row. The script clones the template row and renumbers the field names.
	 *
	 * @param int   $index  Position in the list.
	 * @param array $model  The model.
	 * @param int   $images How many images the product has.
	 * @param array $invalid Names of this row's fields the last save did not keep.
	 * @phpstan-param Model $model
	 * @phpstan-param list<string> $invalid
	 */
	private static function row( int $index, array $model, int $images, array $invalid = array() ): void {
		$field   = 'perf3d_models[' . $index . ']';
		$name_id = 'perf3d-model-name-' . $index;
		$name    = $model['id'] > 0 ? wp_basename( (string) get_attached_file( $model['id'] ) ) : '';
		$poster  = $model['poster'] > 0 ? wp_get_attachment_image( $model['poster'], 'thumbnail', false, array( 'alt' => '' ) ) : '';

		echo '<li class="perf3d-model">';
		echo '<span class="perf3d-model__thumb">' . ( '' !== $poster ? $poster : '<span class="dashicons dashicons-format-image" aria-hidden="true"></span>' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
		echo '<span class="perf3d-model__name" id="' . esc_attr( $name_id ) . '">' . esc_html( $name ) . '</span>';
		echo '<label class="perf3d-model__position">' . esc_html__( 'Position', 'performant-3d-viewer' ) . ' <select name="' . esc_attr( $field . '[after]' ) . '" aria-describedby="' . esc_attr( $name_id ) . '">';
		$selected = min( $model['after'], $images );
		for ( $after = 0; $after <= $images; $after++ ) {
			/* translators: %d: the number of the product image the model comes after. */
			$label = 0 === $after ? __( 'First', 'performant-3d-viewer' ) : sprintf( __( 'After image %d', 'performant-3d-viewer' ), $after );
			echo '<option value="' . esc_attr( (string) $after ) . '"' . selected( $selected, $after, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		printf(
			'<span class="perf3d-model__actions"><button type="button" class="button perf3d-model__poster" aria-describedby="%1$s">%2$s</button> <button type="button" class="button-link button-link-delete perf3d-model__remove" aria-describedby="%1$s">%3$s</button></span>',
			esc_attr( $name_id ),
			esc_html( $model['poster'] > 0 ? __( 'Change poster', 'performant-3d-viewer' ) : __( 'Choose poster', 'performant-3d-viewer' ) ),
			esc_html__( 'Remove', 'performant-3d-viewer' )
		);
		self::convert_notice( $model['id'], $name_id );
		self::look( $field, $model, $invalid );
		echo '<input type="hidden" class="perf3d-model__id" name="' . esc_attr( $field . '[id]' ) . '" value="' . esc_attr( (string) $model['id'] ) . '">';
		echo '<input type="hidden" class="perf3d-model__poster-id" name="' . esc_attr( $field . '[poster]' ) . '" value="' . esc_attr( (string) $model['poster'] ) . '">';
		echo '</li>';
	}

	/**
	 * The row's "Look" fields: background colour, exposure and shadow intensity, closed unless one was not saved.
	 *
	 * @param string $field   The row's field name prefix.
	 * @param array  $model   The model.
	 * @param array  $invalid Names of the fields the last save did not keep.
	 * @phpstan-param Model $model
	 * @phpstan-param list<string> $invalid
	 */
	private static function look( string $field, array $model, array $invalid ): void {
		$labels = self::look_labels();
		$inputs = array(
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

		echo '<details class="perf3d-model__look"' . ( $invalid ? ' open' : '' ) . '><summary>' . esc_html__( 'Look', 'performant-3d-viewer' ) . '</summary>';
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
		echo '<span class="perf3d-model__invalid" aria-live="polite">';
		foreach ( $invalid as $key ) {
			/* translators: %s: the name of a field, e.g. Exposure. */
			echo esc_html( sprintf( __( 'Not saved: %s was not valid.', 'performant-3d-viewer' ), $labels[ $key ] ) ) . ' ';
		}
		echo '</span></fieldset></details>';
	}

	/**
	 * The look fields' labels, by field name.
	 *
	 * @return array<string, string>
	 */
	private static function look_labels(): array {
		return array(
			'bg'       => __( 'Background colour', 'performant-3d-viewer' ),
			'exposure' => __( 'Exposure', 'performant-3d-viewer' ),
			'shadow'   => __( 'Shadow intensity', 'performant-3d-viewer' ),
		);
	}

	/**
	 * The fields the last save did not keep, by attachment ID, from the redirect's query argument. Only IDs that
	 * are numbers and fields on our list are kept, so nothing from the URL is printed.
	 *
	 * @return array<int, list<string>>
	 */
	private static function invalid_from_query(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only names from our own list are used.
		$raw = isset( $_GET[ self::ARG_INVALID ] ) && is_string( $_GET[ self::ARG_INVALID ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG_INVALID ] ) ) : '';
		$out = array();
		foreach ( explode( ',', $raw ) as $pair ) {
			$parts = explode( ':', $pair );
			if ( 2 === count( $parts ) && ctype_digit( $parts[0] ) && isset( self::look_labels()[ $parts[1] ] ) ) {
				$out[ (int) $parts[0] ][] = $parts[1];
			}
		}
		return $out;
	}

	/**
	 * Under an STL's or OBJ's row: why it has no GLB (or, for an OBJ, what is shown with the default material) and "Convert again", or "Prepare for 3D view" if it was never converted.
	 *
	 * @param int    $id      The model's attachment ID.
	 * @param string $name_id ID of the row's name, which describes the button.
	 */
	private static function convert_notice( int $id, string $name_id ): void {
		$status = self::convert_status( $id );
		if ( ! $status['button'] ) {
			return;
		}
		printf(
			'<span class="perf3d-model__stl"><span class="perf3d-model__error" aria-live="polite"%1$s>%2$s</span> <button type="button" class="button perf3d-model__convert" data-attachment="%3$s" aria-describedby="%4$s">%5$s</button></span>',
			'' === $status['error'] ? ' hidden' : '',
			esc_html( $status['error'] ),
			esc_attr( (string) $id ),
			esc_attr( $name_id ),
			esc_html( $status['fresh'] ? __( 'Prepare for 3D view', 'performant-3d-viewer' ) : __( 'Convert again', 'performant-3d-viewer' ) )
		);
	}

	/**
	 * An STL's or OBJ's conversion status: the text to show (the error, or for an OBJ the files shown with the
	 * default material), whether it needs the button, and whether it was never converted. Nothing for other files.
	 *
	 * @param int $id Attachment ID.
	 * @return array{error: string, button: bool, fresh: bool}
	 */
	private static function convert_status( int $id ): array {
		$mime = $id > 0 ? get_post_mime_type( $id ) : false;
		$none = array(
			'error'  => '',
			'button' => false,
			'fresh'  => false,
		);
		if ( ! in_array( $mime, array( Formats::MIME_TYPES['stl'], Formats::MIME_TYPES['obj'] ), true ) ) {
			return $none;
		}
		$metadata = wp_get_attachment_metadata( $id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$error    = $metadata[ StlAttachments::META_ERROR ] ?? '';
		$error    = is_string( $error ) ? $error : '';
		$missing  = $metadata[ ObjAttachments::META_MISSING ] ?? array();
		if ( '' === $error && is_array( $missing ) && $missing ) {
			/* translators: %s: file names, e.g. model.mtl, wood.png. */
			$error = sprintf( __( 'Shown with the default material: %s is not in the media library.', 'performant-3d-viewer' ), implode( ', ', array_map( 'strval', $missing ) ) );
		}
		$no_glb = empty( $metadata[ StlAttachments::META_GLB ] );
		return array(
			'error'  => $error,
			'button' => $no_glb || '' !== $error,
			'fresh'  => '' === $error,
		);
	}

	/**
	 * The product's images: the main image plus the gallery, as WooCommerce stores them.
	 *
	 * @param int $product_id Product ID.
	 */
	private static function image_count( int $product_id ): int {
		$gallery = array_filter( array_map( 'intval', explode( ',', (string) get_post_meta( $product_id, '_product_image_gallery', true ) ) ) );
		return ( get_post_thumbnail_id( $product_id ) > 0 ? 1 : 0 ) + count( $gallery );
	}

	/**
	 * The add button's text when the product has as many models as it can.
	 *
	 * @param int $max The limit.
	 */
	private static function limit_text( int $max ): string {
		/* translators: %d: the most models one product can have. */
		return sprintf( _n( 'A product can have up to %d model.', 'A product can have up to %d models.', $max, 'performant-3d-viewer' ), $max );
	}
}
