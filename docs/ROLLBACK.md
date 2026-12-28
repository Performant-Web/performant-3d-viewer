# Rollback

Performant 3D Viewer 0.1.0 is the first release, so there is no earlier version of this plugin to return to. This page is for three cases: going back to an older zip you kept, turning the plugin off, and deleting it. Each claim below was checked against the code on `main`; the file that proves it is in brackets.

## Before you change anything

- Keep the zip of the version you are running, so you can go back to it.
- **Deleting the plugin is not a rollback step.** Deleting runs the uninstall, which removes the model lists from your products and the GLB files made from STL and OBJ files (see "Deleting the plugin" below). [`uninstall.php`, `src/Uninstaller.php`]

## Going back to an older zip

1. In the admin, go to Plugins → Add New Plugin → Upload Plugin, choose the older zip, and choose "Replace current with uploaded".
2. Do not delete the plugin first. Replacing keeps the database as it is. The uninstall step runs only when a plugin is deleted, not when it is replaced. [`uninstall.php`]
3. Check a product page with a model. [`src/Gallery.php`]

## Turning the plugin off (deactivating)

Deactivating stops the plugin's code from running and deletes nothing. The plugin has no deactivation hook. [no `register_deactivation_hook` in `performant-3d-viewer.php` or `src/`]

While it is off:

- The product gallery shows only WooCommerce's own photos. The "3D models" box is not shown on the product edit screen.
- No viewer script or style loads anywhere.
- The `[performant_3d_viewer]` shortcode is not registered, so pages show its text as it is written. Blocks and the Elementor widget are not shown. [`src/Shortcode.php`, `src/Block.php`, `src/Elementor/Registrar.php`]
- The plugin's MIME types are not added, so WordPress refuses GLB, glTF, STL and OBJ uploads. Models already in the media library stay there. [`src/Uploads.php`]

Reactivating restores everything, because nothing was changed.

## What the plugin stores

The plugin writes only the following. It has no options, custom tables, transients, scheduled events, user meta or REST routes. [searched `src/`, `blocks/`, `performant-3d-viewer.php` for `add_option`, `update_option`, `set_transient`, `wp_schedule`, `CREATE TABLE`, `register_rest_route`]

- **On each product:** the post meta `_perf3d_models`, a list of the product's models with their poster images, places in the gallery and "Look" settings. [`src/ProductModels.php`]
- **On each STL or OBJ attachment:** the attachment metadata keys `perf3d_glb` (the GLB's path, relative to uploads), `perf3d_glb_error` (why a conversion failed) and `perf3d_obj_missing` (the MTL or image file an OBJ could not find). [`src/StlAttachments.php`, `src/ObjAttachments.php`]
- **In the uploads folder:** one GLB file beside each STL or OBJ file, named after it (`<name>.glb`, or `<name>-1.glb` and so on when the name is taken). [`src/GlbFiles.php`]

Your uploaded GLB, glTF, STL, OBJ and MTL files and their images are never changed by the plugin. They stay in the media library. [`src/StlToGlb.php`, `src/ObjToGlb.php` write only the new GLB]

## Deleting the plugin

Deleting runs `uninstall.php`, which removes the following. On a multisite network, this runs on every site. [`uninstall.php`, `src/Uninstaller.php`]

- `_perf3d_models` from every post, so no product shows its models any more.
- For every STL and OBJ attachment: the GLB file beside it, and the three attachment metadata keys above.

It does not remove your uploaded models, STL, OBJ or MTL files, or any images.

Before you delete, note each product's models from its "3D models" box, because deleting removes them. Reinstalling does not bring them back: add each model to its product again. An STL or OBJ file's GLB is made again when the file is uploaded again.
