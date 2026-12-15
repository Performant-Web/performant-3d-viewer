=== Performant 3D Viewer for WooCommerce ===
Tags: 3d, model viewer, glb, woocommerce, product gallery
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

3D model viewer for WordPress and WooCommerce: show GLB/glTF models with textures in product galleries, lightboxes and pages, fast on mobile.

== Description ==

Performant 3D Viewer for WooCommerce is in development and not yet released.

= Shortcode =

`[performant_3d_viewer id="123" poster="456" alt="Oak chair"]` shows the GLB or glTF file with attachment ID 123. Visitors see the poster image (attachment 456) and a "View in 3D" button. The 3D viewer only loads when they press it, so the page stays fast. If the viewer can't start, the poster stays and "3D view unavailable" is shown.

`[performant_3d_viewer]` without an ID, on a single product page, shows all of that product's models from its "3D models" box, in the box's order, each with its own poster. Use it in a page builder's product template (for example Oxygen) whose gallery doesn't show the models. Anywhere else it shows nothing.

Developers can change the viewer's attributes with the `perf3d_viewer_attributes` filter.

= Third-party libraries =

Everything is served from your own site. Nothing is loaded from a CDN or any outside service.

* model-viewer 4.4.0 by Google, Apache-2.0, https://github.com/google/model-viewer (includes three.js, MIT, https://github.com/mrdoob/three.js).
* Draco glTF decoder by Google, Apache-2.0, https://github.com/google/draco, from three.js 0.183.2.
* Basis Universal transcoder by Binomial, Apache-2.0, https://github.com/BinomialLLC/basis_universal, from three.js 0.183.2.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

WooCommerce is needed for the product gallery and the 3D models box; the shortcode works on any WordPress site.

= Which themes and page builders work? =

Tested on every release: Storefront, Twenty Twenty-Five and Astra.
Checked by hand before each release: Oxygen and Elementor.
If your theme or page builder shows its own product gallery instead of WooCommerce's, add the model with the `[performant_3d_viewer]` shortcode where you want it.
Tell us about any theme where the model doesn't appear.

= What happens when I delete the plugin? =

Deleting the plugin removes which models are shown on which products. Your uploaded models and images stay in the media library. The GLB files the plugin made from your STL files are deleted too; the STL files stay.

== Changelog ==

= 0.1.0 =
* In development.
* New: the `[performant_3d_viewer]` shortcode, with a poster and a "View in 3D" button. The viewer loads only when a visitor presses the button.
* New: a "3D models" box on the product edit screen. Add GLB and glTF models from the media library, give each a poster image and a place among the product's images, and remove them.
* New: models show in the WooCommerce product gallery, mixed with the product's images at the places you chose, each with its own thumbnail. The 3D viewer loads only when a shopper opens it. The lightbox shows the model's poster for now.
* Fix: on a variable product whose gallery starts with a model, choosing a variation shows its image in the main image's slide and thumbnail, and "Clear" restores it, as without the plugin. The model slide stays as it is.
* New: WooCommerce lists the plugin as compatible with the cart and checkout blocks, and the Plugins screen shows which WooCommerce versions it supports.
* Fix: a model whose gallery slide is out of view when "View in 3D" is pressed now loads, instead of waiting until it scrolls into view.
* New: users who can edit products can upload GLB, glTF and STL files to the media library; each file is checked by its content.
* New: the plugin works without WooCommerce as a plain 3D viewer through the shortcode; without WooCommerce, users who can edit posts and upload files can upload models. The product gallery and the 3D models box appear when WooCommerce is active.
* New: an uploaded STL file (binary or ASCII) is converted once to a GLB model beside it, light grey with a default material, for the viewer. The STL itself stays in the media library unchanged. Files over 2,000,000 triangles are not converted (filter `perf3d_stl_max_triangles`).
* New: `[performant_3d_viewer]` without an ID shows the current product's models from its "3D models" box, so a page builder's single-product template (such as Oxygen's) can show them.
* New: deleting the plugin removes which models are shown on which products, and the GLB files it made from STL files, on every site of a network. Your uploaded models, STL files and images stay in the media library.
* New: Tools → Site Health → Info has a "Performant 3D Viewer" section (versions, WooCommerce and HPOS, how many products have models, the theme's gallery support) that "Copy site info to clipboard" includes, for support requests. Nothing personal is in it, and nothing is sent anywhere.
* Docs: a "Which themes and page builders work?" FAQ entry lists the themes tested on every release and the page builders checked by hand.
