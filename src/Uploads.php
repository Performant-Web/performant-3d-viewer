<?php
/**
 * Lets users who can edit products (or, without WooCommerce, edit posts and upload files) upload GLB, glTF, STL and OBJ files, and the MTL files that go with OBJ, checked by content.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Upload filters for the 3D formats (SPEC §6 F1 and F6, §10). No options, no queries.
 */
final class Uploads {

	/**
	 * Largest glTF accepted. A bigger one almost always means the model belongs in a GLB.
	 */
	const GLTF_MAX_BYTES = 10 * MB_IN_BYTES;

	/** How much of an OBJ or MTL file is read to judge it. */
	const TEXT_HEAD_BYTES = 64 * KB_IN_BYTES;

	/**
	 * OBJ statements the reader knows, plus comments; the reader ignores others, so they don't refuse a file (SPEC §12 F7).
	 */
	const OBJ_STATEMENT = '/^(?:#|(?:v|vn|vt|vp|f|s|l|p|o|g|usemtl|mtllib)[ \t])/';

	/**
	 * Hook the filters.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'upload_mimes', array( self::class, 'add_mime_types' ), 10, 2 );
		add_filter( 'wp_check_filetype_and_ext', array( self::class, 'check_file' ), 10, 5 );
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'refuse_split_gltf' ) );
	}

	/**
	 * Add the three formats to the allowed types, for users who can edit products.
	 *
	 * @param mixed                    $mimes Extension pattern => MIME type (an array, unless another plugin broke it).
	 * @param int|\WP_User|string|null $user  The user, or null for the current user.
	 * @return mixed
	 */
	public static function add_mime_types( $mimes, $user = null ) {
		if ( ! is_array( $mimes ) || ! self::user_may_upload( $user ) ) {
			return $mimes;
		}
		return array_merge( $mimes, Formats::MIME_TYPES, Formats::COMPANION_TYPES );
	}

	/**
	 * Decide our three extensions by their content. Core can't: fileinfo reports them as
	 * octet-stream, JSON or plain text, which don't match the extension.
	 *
	 * @param mixed                      $data      Values for 'ext', 'type' and 'proper_filename'.
	 * @param string                     $file      Full path to the file.
	 * @param string                     $filename  The name of the file as uploaded.
	 * @param array<string, string>|null $mimes     Allowed types, or null for the defaults.
	 * @param string|false               $real_mime What fileinfo reports, if it ran.
	 * @return array<string, mixed>
	 */
	public static function check_file( $data, $file, $filename, $mimes = null, $real_mime = false ) {
		unset( $real_mime );
		$ext = self::our_extension( (string) $filename, $mimes );
		if ( null === $ext || ! self::user_may_upload() ) {
			return $data;
		}
		$valid = self::is_valid( $ext, (string) $file );

		$data                    = is_array( $data ) ? $data : array();
		$data['ext']             = $valid ? $ext : false;
		$data['type']            = $valid ? self::mime_for( $ext ) : false;
		$data['proper_filename'] = false;
		return $data;
	}

	/**
	 * Give a glTF that needs separate files, or is too large, its own message.
	 *
	 * @param mixed $file The upload: 'name', 'tmp_name', 'error', ….
	 * @return mixed
	 */
	public static function refuse_split_gltf( $file ) {
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || ! isset( $file['name'], $file['tmp_name'] ) ) {
			return $file;
		}
		if ( 'gltf' !== self::our_extension( (string) $file['name'] ) || ! self::user_may_upload() ) {
			return $file;
		}
		if ( 'needs_files' === self::gltf_status( (string) $file['tmp_name'] ) ) {
			$file['error'] = __( 'This glTF file needs separate files or is too large. Export the model as GLB (one file) and upload that.', 'performant-3d-viewer' );
		}
		return $file;
	}

	/**
	 * Whether a file's content is what its extension says.
	 *
	 * @param string $ext  One of our extensions.
	 * @param string $path Full path to the file.
	 * @return bool
	 */
	private static function is_valid( $ext, $path ) {
		if ( 'gltf' === $ext ) {
			return 'ok' === self::gltf_status( $path );
		}
		if ( 'obj' === $ext || 'mtl' === $ext ) {
			return self::is_text_model( $ext, $path );
		}
		return self::content_matches( $ext, $path );
	}

	/**
	 * The MIME type of one of our extensions, models or companions.
	 *
	 * @param string $ext An extension from Formats::MIME_TYPES or Formats::COMPANION_TYPES.
	 * @return string
	 */
	private static function mime_for( $ext ) {
		return (string) ( Formats::MIME_TYPES[ $ext ] ?? Formats::COMPANION_TYPES[ $ext ] ?? '' );
	}

	/**
	 * The capability needed when no filter changes it.
	 */
	public static function default_capability(): string {
		// Without WooCommerce nobody has edit_products, so the shortcode's users (editors and up) get it instead.
		return class_exists( 'WooCommerce' ) ? 'edit_products' : 'upload_files';
	}

	/**
	 * The capability needed to upload our formats, after the perf3d_upload_capability filter.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to upload GLB, glTF and STL files.
		 *
		 * @param string $capability Default 'edit_products' (WooCommerce's shop managers and administrators);
		 *                           'upload_files', together with 'edit_posts', when WooCommerce isn't active.
		 */
		return (string) apply_filters( 'perf3d_upload_capability', self::default_capability() );
	}

	/**
	 * Whether the user may upload our formats.
	 *
	 * @param int|\WP_User|string|null $user The user, or null for the current user.
	 * @return bool
	 */
	private static function user_may_upload( $user = null ) {
		$default    = self::default_capability();
		$capability = self::capability();
		$needed     = 'upload_files' === $capability && 'upload_files' === $default ? array( $capability, 'edit_posts' ) : array( $capability );

		foreach ( $needed as $cap ) {
			if ( ! self::user_has( $user, $cap ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the user has a capability.
	 *
	 * @param int|\WP_User|string|null $user       The user, or null for the current user.
	 * @param string                   $capability The capability.
	 * @return bool
	 */
	private static function user_has( $user, $capability ) {
		if ( $user instanceof \WP_User || ( is_numeric( $user ) && (int) $user > 0 ) ) {
			return user_can( $user instanceof \WP_User ? $user : (int) $user, $capability );
		}
		return current_user_can( $capability );
	}

	/**
	 * Our extension for a file name, if it is one of ours and allowed by $mimes.
	 *
	 * @param string                     $filename File name.
	 * @param array<string, string>|null $mimes    Allowed types, or null for the defaults.
	 * @return string|null
	 */
	private static function our_extension( $filename, $mimes = null ) {
		$checked = wp_check_filetype( $filename, $mimes );
		$ext     = is_string( $checked['ext'] ) ? strtolower( $checked['ext'] ) : '';
		$known   = array_merge( Formats::MIME_TYPES, Formats::COMPANION_TYPES );
		if ( ! isset( $known[ $ext ] ) || $known[ $ext ] !== $checked['type'] ) {
			return null;
		}
		return $ext;
	}

	/**
	 * Whether a GLB or STL file's content is what its extension says.
	 *
	 * @param string $ext  'glb' or 'stl'.
	 * @param string $path Full path to the file.
	 * @return bool
	 */
	private static function content_matches( $ext, $path ) {
		$size = is_readable( $path ) ? filesize( $path ) : false;
		$head = false === $size ? false : file_get_contents( $path, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary upload.
		if ( false === $head ) {
			return false;
		}
		return 'glb' === $ext ? self::is_glb( $head, $size ) : self::is_stl( $head, $size );
	}

	/**
	 * OBJ or MTL text: no NUL byte in its first 64 KB, and the line that makes it that format. An OBJ's
	 * lines must all be ones OBJ_STATEMENT allows. A line cut off at the 64 KB edge is not judged.
	 *
	 * @param string $ext  'obj' or 'mtl'.
	 * @param string $path Full path to the file.
	 * @return bool
	 */
	private static function is_text_model( $ext, $path ) {
		$size = is_readable( $path ) ? filesize( $path ) : false;
		$head = false === $size ? false : file_get_contents( $path, false, null, 0, self::TEXT_HEAD_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary upload.
		if ( ! is_string( $head ) || false !== strpos( $head, "\0" ) ) {
			return false;
		}
		$lines = explode( "\n", $head );
		if ( $size > self::TEXT_HEAD_BYTES ) {
			array_pop( $lines );
		}
		$lines = array_values( array_filter( array_map( 'trim', $lines ), static fn( string $line ): bool => '' !== $line ) );
		if ( 'mtl' === $ext ) {
			return array() !== preg_grep( '/^newmtl[ \t]/', $lines );
		}
		return array() !== preg_grep( '/^v[ \t]/', $lines )
			&& array() === preg_grep( self::OBJ_STATEMENT, $lines, PREG_GREP_INVERT );
	}

	/**
	 * GLB: magic 'glTF', version 2, and the length field equals the file size.
	 *
	 * @param string $head The first bytes of the file.
	 * @param int    $size File size in bytes.
	 * @return bool
	 */
	private static function is_glb( $head, $size ) {
		if ( strlen( $head ) < 12 || 'glTF' !== substr( $head, 0, 4 ) ) {
			return false;
		}
		$fields = unpack( 'Vversion/Vlength', $head, 4 );
		return is_array( $fields ) && 2 === $fields['version'] && $size === $fields['length'];
	}

	/**
	 * STL: binary (84 + 50 × triangle count bytes) or ASCII ('solid' … 'facet').
	 *
	 * @param string $head The first bytes of the file.
	 * @param int    $size File size in bytes.
	 * @return bool
	 */
	private static function is_stl( $head, $size ) {
		if ( strlen( $head ) >= 84 ) {
			$count = unpack( 'V', $head, 80 );
			if ( is_array( $count ) && 84 + 50 * $count[1] === $size ) {
				return true;
			}
		}
		return 0 === strncasecmp( ltrim( $head ), 'solid', 5 ) && false !== stripos( $head, 'facet' );
	}

	/**
	 * A glTF's status: 'ok', 'needs_files' (external buffers or images, or too large) or 'invalid'.
	 *
	 * @param string $path Full path to the file.
	 * @return string
	 */
	private static function gltf_status( $path ) {
		$size = is_readable( $path ) ? filesize( $path ) : false;
		if ( false === $size ) {
			return 'invalid';
		}
		if ( $size > self::GLTF_MAX_BYTES ) {
			return 'needs_files';
		}
		$json = json_decode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary upload.
		if ( ! $json instanceof \stdClass || ! isset( $json->asset->version ) || ! is_string( $json->asset->version )
			|| 0 !== strpos( $json->asset->version, '2.' ) ) {
			return 'invalid';
		}
		foreach ( array( 'buffers', 'images' ) as $list ) {
			foreach ( (array) ( $json->$list ?? array() ) as $item ) {
				if ( is_object( $item ) && isset( $item->uri ) && ( ! is_string( $item->uri ) || 0 !== strpos( $item->uri, 'data:' ) ) ) {
					return 'needs_files';
				}
			}
		}
		return 'ok';
	}
}
