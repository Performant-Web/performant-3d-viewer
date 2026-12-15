<?php
/**
 * Removes what the plugin stored, on every site, when it is deleted.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Deletes every product's model list and the GLBs made from STL files, with their metadata keys
 * (SPEC §10). The store's uploads, models, STLs and posters, stay in the media library.
 * The plugin has no options; any added later are deleted in clean_site().
 */
final class Uninstaller {

	/**
	 * Clean the current site, or every site of a network. A site that fails doesn't stop the others;
	 * the first failure is thrown again at the end, with the current site restored.
	 *
	 * @return void
	 * @throws \Throwable The first site's failure, after every site was tried.
	 */
	public static function run() {
		if ( ! is_multisite() ) {
			self::clean_site();
			return;
		}
		$failure = null;
		$sites   = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				self::clean_site();
			} catch ( \Throwable $e ) {
				$failure = $failure ?? $e;
			} finally {
				restore_current_blog();
			}
		}
		if ( null !== $failure ) {
			throw $failure;
		}
	}

	/**
	 * Clean the current site.
	 *
	 * @return void
	 */
	private static function clean_site() {
		delete_post_meta_by_key( ProductModels::META_KEY );
		self::delete_derived_glbs();
	}

	/**
	 * Delete each STL attachment's GLB and the two metadata keys; the STL and its attachment stay.
	 *
	 * @return void
	 */
	private static function delete_derived_glbs() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'post_mime_type' => Formats::MIME_TYPES['stl'],
				'fields'         => 'ids',
				'numberposts'    => -1,
			)
		);
		foreach ( $ids as $id ) {
			$metadata = wp_get_attachment_metadata( (int) $id, true );
			if ( ! is_array( $metadata ) ) {
				continue;
			}
			StlAttachments::delete_glb( (int) $id );
			if ( array_key_exists( StlAttachments::META_GLB, $metadata ) || array_key_exists( StlAttachments::META_ERROR, $metadata ) ) {
				unset( $metadata[ StlAttachments::META_GLB ], $metadata[ StlAttachments::META_ERROR ] );
				wp_update_attachment_metadata( (int) $id, $metadata );
			}
		}
	}
}
