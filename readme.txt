=== Performant 3D Viewer for WooCommerce ===
Tags: 3d, model viewer, glb, woocommerce, product gallery
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

3D models in the WooCommerce product gallery, beside your photos, with textures that look the way they do in your CAD tool.

== Description ==

3D models in the WooCommerce product gallery, beside your photos, with textures that look the way they do in your CAD tool.

Many 3D viewers put the model next to the product gallery, or in place of it, instead of among your photos. Models often show up white or without their colours, and full screen breaks on iPhone. This plugin puts each model in the gallery itself, shows it with its own colours and textures, and has a full screen that works on phones.

What it does, free and complete:

* Put 3D models (GLB or glTF) in your product gallery, between your photos, each with its own thumbnail and poster image.
* Full screen with zoom and orbit, on iPhone too. Go through all the product's photos and models without leaving it.
* Colours and textures as your CAD tool shows them.
* A block and a shortcode for page builders and block themes that show their own gallery.
* STL files shown with a neutral material.

= What it never does =

* Nothing loads on pages without a model: the 3D viewer only loads when a shopper opens a model.
* It never replaces, hides or reorders your product photos.
* Nothing comes from a CDN or any outside service: everything is served from your own site.
* No tracking, and nothing is sent anywhere.
* Uninstalling it leaves your uploaded models and images in the media library.

= Shortcode =

`[performant_3d_viewer id="123" poster="456" alt="Oak chair"]` shows the GLB or glTF file with attachment ID 123. Visitors see the poster image (attachment 456) and a "View in 3D" button. The 3D viewer only loads when they press it, so the page stays fast. If the viewer can't start, the poster stays and "3D view unavailable" is shown.

`[performant_3d_viewer]` without an ID, on a single product page, shows all of that product's models from its "3D models" box, in the box's order, each with its own poster. Use it in a page builder's product template (for example Oxygen) whose gallery doesn't show the models. Anywhere else it shows nothing.

Developers can change the viewer's attributes with the `perf3d_viewer_attributes` filter.

= Block =

The "3D Viewer" block does the same in the block editor and in block themes: choose a GLB or glTF model from the media library, and optionally a poster image and alt text in the block's settings. The editor shows the poster as a preview; the 3D view is on the published page.

In a block theme's Single Product template (Appearance → Editor → Templates → Single Product), leave the block without a model: each product page then shows that product's models from its "3D models" box.

= Elementor =

With Elementor 3.5 or newer, the "Performant 3D Viewer" widget (General) has a 3D model, a poster image and alt text. It shows what the shortcode shows, and loads nothing on pages without a model. Left without a model on a product page, it shows that product's models. The editor shows a poster in its place, not the 3D view.

= Showing a model outside the product gallery =

If your theme or page builder doesn't show the product gallery, add a model where you want it with either:

* The block: in the block editor, click Add block (+), search for "3D Viewer" (it is in the Media category) and choose a GLB or glTF model. Its Settings panel has the poster image and the alt text.
* The shortcode, for page builders: `[performant_3d_viewer id="123" poster="456" alt="Oak chair" class="my-class"]`. `id` is the model's attachment ID in the media library. `poster` is the attachment ID of the poster image, `alt` is the alt text and `class` adds CSS classes to the viewer. `bg` (a colour like #ffffff, or `transparent`), `exposure` (0.2 to 3) and `shadow` (0 to 2) set the look and win over the values saved in the product's "3D models" box; a value that is not valid is ignored. Only `id` is needed, except on a single product page, where the shortcode can be used without it (see Shortcode above).

= Third-party libraries =

Everything is served from your own site. Nothing is loaded from a CDN or any outside service.

* model-viewer 4.4.0 by Google, Apache-2.0, https://github.com/google/model-viewer (includes three.js, MIT, https://github.com/mrdoob/three.js).
* Draco glTF decoder by Google, Apache-2.0, https://github.com/google/draco, from three.js 0.183.2.
* Basis Universal transcoder by Binomial, Apache-2.0, https://github.com/BinomialLLC/basis_universal, from three.js 0.183.2.

== Installation ==

1. In your WordPress admin, go to Plugins → Add New Plugin and search for "Performant 3D Viewer".
2. Install and activate it.
3. Edit a product. In the "3D models" box, add a GLB model from the media library and choose its place among the product's images.
4. Update the product.

There is nothing else to set up.

== Screenshots ==

1. Where does the model show? In the product gallery, between the photos, with its own thumbnail.
2. Can shoppers look closer? Full screen, with Previous and Next to go through every photo and model.
3. Does it work on a phone? Yes, full screen covers the screen, on iPhone too.
4. How do I add a model? In the "3D models" box on the product edit screen: choose the model, its poster and its place.
5. What about pages and page builders? The "3D Viewer" block, here in the editor with a model chosen.

== Frequently Asked Questions ==

= The screenshot says "Could not save the screenshot." =

The browser refused to make or save the image, often an old browser or a phone that blocks downloads. Press the button again, or try another browser. Nothing is sent anywhere; the file is made on your own device.

= Do I need WooCommerce? =

WooCommerce is needed for the product gallery and the 3D models box; the shortcode works on any WordPress site.

= Which themes and page builders work? =

Tested on every release: Storefront, Twenty Twenty-Five and Astra.
Checked by hand before each release: Oxygen and Elementor.
If your theme or page builder shows its own product gallery instead of WooCommerce's, add the model with the "3D Viewer" block or the `[performant_3d_viewer]` shortcode where you want it.
Tell us about any theme where the model doesn't appear.

= What happens when I delete the plugin? =

Deleting the plugin removes which models are shown on which products. Your uploaded models and images stay in the media library. The GLB files the plugin made from your STL files are deleted too; the STL files stay.

= OBJ models =

An OBJ file is converted once, when you upload it, to a GLB model beside it. Upload its MTL file and its texture images to the media library first (the OBJ looks them up by file name) to get the colours and textures. Without them the model shows with the default material, and the "3D models" box says which file is missing; upload it and choose "Convert again". If the conversion fails, the box says why, with "Convert again":

* The OBJ has more than 2,000,000 triangles (filter `perf3d_obj_max_triangles`).
* The OBJ file could not be read.
* The file has no faces.
* The OBJ's texture images are larger than 32 MB together (filter `perf3d_obj_max_texture_bytes`).

= 3D view unavailable =

Shoppers see this under the poster when the 3D viewer can't start. Either their browser has no WebGL (it is turned off, or the device is too old), or the model file can't be loaded: it was moved or deleted, or a security plugin, firewall or CDN rule blocks it.

To fix it, open the model in Media → Library and open its file URL in a new tab. If the file doesn't download, upload the model again and choose it again in the product's "3D models" box. If it downloads, try the product page in another browser: if the model shows there, the first browser has WebGL turned off.

= Not saved: Exposure was not valid. =

A model's "Look" section in the product's "3D models" box keeps only values it accepts: a background colour like #ff0000 (or empty for transparent), an exposure from 0.2 to 3 and a shadow intensity from 0 to 2. The message names the field that was not saved; the others were saved. Enter a value in range and update the product again.

= Why does "Size" not change the product gallery? =

"Size" in a model's "Look" (Default, a height in pixels, or a ratio such as 16:9) sets the box of the shortcode and the block, so the page does not move when the viewer starts. In the product gallery the size of your gallery is kept.

= The environment image is missing. =

A model's environment image (in "Look" in the product's "3D models" box) was deleted from the media library, or is no longer a JPEG, PNG or WebP image. The product page ignores it and keeps the default lighting. Choose another image, or select "Remove", and update the product.

= This glTF file needs separate files or is too large. Export the model as GLB (one file) and upload that. =

A glTF file (.gltf) that points to other files (a .bin buffer or texture images) can't be uploaded on its own, and neither can a glTF over 10 MB. Export the model from your 3D or CAD tool as GLB, which puts the model, buffers and textures in one file, and upload the .glb file instead.

= Sorry, you are not allowed to upload this file type. =

WordPress shows this message when it refuses a file. For a GLB, glTF, STL or OBJ file there are two causes.

* Your account may not upload models. With WooCommerce, users who can edit products (shop managers and administrators) can. Without WooCommerce, users who can edit posts and upload files (editors and administrators) can. A developer can change this with the `perf3d_upload_capability` filter.
* The file's content doesn't match its extension: for example a renamed file, a file that was cut short while copying, or a glTF version 1 file. Each file is checked by what is inside, not by its name. Export the model again from your 3D or CAD tool, as GLB if you can, and upload the new file.

= The uploaded file exceeds the upload_max_filesize directive in php.ini. =

The model is bigger than your server lets anyone upload. The media library may say "… exceeds the maximum upload size for this site." instead; Media → Add Media File shows the limit. Ask your host to raise `upload_max_filesize` and `post_max_size` in PHP.

A smaller file loads faster for shoppers too: the viewer supports Draco-compressed GLB files, which most 3D tools can export and are often several times smaller.

= This file is too big. Files must be less than 1500 KB in size. =

On a multisite network, the network has its own upload limit, 1500 KB unless the network admin changes it, which is less than a typical 5 to 10 MB model. Ask the network admin to raise "Max upload file size" in Network Admin → Settings. Exporting the model as a Draco-compressed GLB makes it smaller too.

= A product can have up to 10 models. =

The "3D models" box shows this instead of its add button when the product has as many models as it can: 10 unless a developer changes it with the `perf3d_max_models` filter. Remove a model to add another.

= Which filters can developers use? =

* `perf3d_viewer_attributes`: the attributes the viewer gets (for example `camera-controls`, `touch-action`, `tone-mapping`, `environment-image` and `loading`), and the model's attachment ID. Return the attribute array.
* `perf3d_max_models`: the most models one product can have. Default 10; it gets the product ID.
* `perf3d_upload_capability`: the capability needed to upload GLB, glTF, STL and OBJ files, and the MTL files that go with OBJ. Default `edit_products`, or `upload_files` (together with `edit_posts`) when WooCommerce isn't active.
* `perf3d_stl_max_triangles`: the most triangles an STL file may have to be converted to a GLB model. Default 2,000,000.
* `perf3d_obj_max_triangles`: the most triangles an OBJ file may have to be converted to a GLB model. Default 2,000,000.
* `perf3d_obj_max_texture_bytes`: the most bytes of texture images one OBJ may use together. Default 32 MB.

== Privacy ==

Performant 3D Viewer sends nothing from your site: no tracking, no usage statistics, no cookies and no outside services. The 3D viewer and everything it loads are served from your own site.

It stores, for each product, which 3D models are shown, their poster images and their places in the gallery. When you upload an STL file, it saves a GLB copy beside it in your uploads folder for the viewer. It stores nothing about your visitors or customers.

Deleting the plugin removes which models are shown on which products and the GLB copies it made; your uploaded models and images stay in the media library.

== Changelog ==

= 0.1.0 =
* In development.
* New: a "Performant 3D Viewer" Elementor widget with a model, poster and alt text, registered only when Elementor 3.5 or newer is active.
* New: a "Screenshot" button saves the current view as a PNG in the visitor's browser; "Show the screenshot button" in "Look" in the "3D models" box turns it off for a model.
* New: a size for each model (Default, a height or a ratio) in "Look" in the "3D models" box, used by the shortcode and the block and never in the gallery.
* New: an environment image for each model, chosen in "Look" in the "3D models" box, with a notice when the image has gone missing.
* New: the shortcode and the block take a background colour, exposure and shadow (`bg`, `exposure`, `shadow`) that win over the values saved for the model.
* New: the `[performant_3d_viewer]` shortcode, with a poster and a "View in 3D" button. The viewer loads only when a visitor presses the button.
* New: a "3D models" box on the product edit screen. Add GLB and glTF models from the media library, give each a poster image and a place among the product's images, and remove them.
* New: models show in the WooCommerce product gallery, mixed with the product's images at the places you chose, each with its own thumbnail. The 3D viewer loads only when a shopper opens it. The lightbox shows the model's poster for now.
* Fix: on a variable product whose gallery starts with a model, choosing a variation shows its image in the main image's slide and thumbnail, and "Clear" restores it, as without the plugin. The model slide stays as it is.
* New: WooCommerce lists the plugin as compatible with the cart and checkout blocks, and the Plugins screen shows which WooCommerce versions it supports.
* Fix: pages without a 3D model no longer run an extra database query for WooCommerce's compatibility list.
* Fix: once a model has loaded, its poster image no longer shows behind it, in the page or in full screen. The poster still shows while the model loads and again if it fails.
* Fix: a model whose gallery slide is out of view when "View in 3D" is pressed now loads, instead of waiting until it scrolls into view.
* New: users who can edit products can upload GLB, glTF, STL and OBJ files, and the MTL files that go with OBJ, to the media library; each file is checked by its content.
* New: the 3D Viewer block lets an editor choose an STL model, as the shortcode and the product gallery already do. An STL that couldn't be converted shows a note in the editor and nothing on the page.
* New: the plugin works without WooCommerce as a plain 3D viewer through the shortcode; without WooCommerce, users who can edit posts and upload files can upload models. The product gallery and the 3D models box appear when WooCommerce is active.
* New: an uploaded STL file (binary or ASCII) is converted once to a GLB model beside it, light grey with a default material, for the viewer. The STL itself stays in the media library unchanged. Files over 2,000,000 triangles are not converted (filter `perf3d_stl_max_triangles`).
* New: `[performant_3d_viewer]` without an ID shows the current product's models from its "3D models" box, so a page builder's single-product template (such as Oxygen's) can show them.
* New: deleting the plugin removes which models are shown on which products, and the GLB files it made from STL files, on every site of a network. Your uploaded models, STL files and images stay in the media library.
* New: Tools → Site Health → Info has a "Performant 3D Viewer" section (versions, WooCommerce and HPOS, how many products have models, the theme's gallery support) that "Copy site info to clipboard" includes, for support requests. Nothing personal is in it, and nothing is sent anywhere.
* Docs: a "Which themes and page builders work?" FAQ entry lists the themes tested on every release and the page builders checked by hand.
* Docs: a troubleshooting FAQ with an entry for each message a store owner can meet ("3D view unavailable", a refused upload, an upload size limit, the models limit), its cause and fix, and an entry listing the developer filters.
* New: a started viewer has "Full screen" and "Reset view" buttons. Full screen uses the browser's own full screen, and on iPhone a view that covers the screen. Escape leaves it. "Reset view" turns the model back to its starting view.
* New: in the product gallery, full screen has "Previous" and "Next" buttons (and the arrow keys, and a swipe on an image) to go through all the product's images and models in gallery order without leaving full screen.
* New: the "3D Viewer" block, the same viewer as the shortcode, for pages and block themes.
* New: the "3D Viewer" block with no model chosen shows the current product's models on a single product page, so a block theme's Single Product template can show each product's models.
* Docs: the readme describes what the plugin does and never does, how to install it, and the screenshots.
* Docs: a Privacy section in the readme says what the plugin stores and that nothing leaves your site.
* Docs: a "Showing a model outside the product gallery" section says how to add the block or the shortcode, and what each shortcode attribute does.
* New: STL models work wherever a GLB does: the "3D models" box, the product gallery and the shortcode show the GLB made from the STL. An STL that couldn't be converted shows why in the box, with a "Convert again" button. If that request fails, the box says so and the button can be used again.
* New: an uploaded OBJ file is converted once to a GLB model, with the colours and textures of its MTL and images from the media library, and shows in the "3D models" box, the gallery, the shortcode and the block as an STL does.
* New: each model in the "3D models" box has a "Look" section with a background colour, exposure and shadow intensity. A value that is not valid is not saved, and the box says which: "Not saved: Exposure was not valid."
* New: deleting the plugin also removes the GLB files it made from OBJ files, as it does for STL files. Your OBJ and MTL files and their images stay in the media library.
* Fix: on an iPhone, full screen from a model slide in the product gallery now covers the screen at once. It used to start one slide-width to the side while the slider eased back, and leaving made the slider glide in.
