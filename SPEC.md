# SPEC: Performant 3D Viewer (for WooCommerce)

| Field | Value |
| --- | --- |
| Slug | `performant-3d-viewer` |
| Status | approved (Mike, 12-12, factory#319) |
| Last updated | 2026-12-16 |
| Minimum versions | WordPress 6.8, PHP 8.0 (as cm; factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-3d-viewer.md`; data in Performant-Web/plugin-scout |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |

## 1. One-liner
3D models in the WooCommerce product gallery, beside your photos, with textures that look the way they do in your CAD tool.

## 2. Who has the problem
Stores selling physical products who already have 3D files (makers, building products, furniture, parts). The first real user is Mike's neighbour: WooCommerce on Oxygen, exporting GLB with textures, on the 3D Viewer plugin today.

## 3. The pains we fix (from support threads; the low-star reviews are few)
- **P1 Gallery:** models can't sit *in* the product gallery with the photos. Free tiers put the model next to the gallery or replace it; mixing them is a paid feature.
- **P2 Full screen and toggle:** no good full-screen view, and no switching between images and the model in one viewer.
- **P3 Textures and colour:** "no colour", "white model", "texture not showing", degraded quality.
- **P4 Mobile and Safari:** full screen broken on iOS, crashes on zoom, Safari bugs.
- **P5 Themes and builders:** breaks with Elementor, Avada, Salient, Flatsome and Oxygen templates.
- **P6 Updates break working sites:** models disappear after a plugin update.

## 4. Competitors and our angle
The leader (3D Viewer by bPlugins, 9,000+ installs) is maintained and well rated, so this isn't a broken incumbent. **Our angle:** the gallery integration everyone charges for is **free**, with colour that's right and iPhone full screen that works. Small market (about 13k installs across the category). We build it because a real user needs it today, the free tier is small enough to ship fast, and the Pro gate is proven (every competitor sells it).

### Parity with the closest competitor's free version

Read from its wordpress.org page on 2026-12-16 (the description only; the plugin was not installed). **v0.1** rows must each be covered by an issue; **later** rows are not built before the first release; **decide** rows are Mike's (design-guidance 1 and 2: parity where people expect it, and a free version more generous than theirs). Mike's answers are from the planning chat, 2026-12-16 19:09 Toronto (factory#486).

Against **3D Viewer by bPlugins** (2.1.3), free. Its page was read twice on 2026-12-16 with different results: factory#486 recorded it as closed since December 4; a later read showed no closure and a version dated December 8. Check again before our release.

| Their free version | Ours | Where |
| --- | --- | --- |
| GLB, glTF, with Draco and KTX2 compression | built | F1, F4 |
| STL | built for upload and conversion; the panel, gallery, shortcode and block are v0.1 (#26) | F6 |
| OBJ | later, free (Mike, 12-16) | F7 |
| STEP, FBX, 3MF and other CAD and mesh formats | **decide**; recommended: stays a Pro candidate. #486 did not list these as free there, so Mike answered without knowing it. He has since said one working file type is enough for the first user: GLB, which is built | Pro candidates |
| AR: place the model in a room, on Android and iPhone | later: research first (Mike, 12-16); iPhone needs a second file format (USDZ) | §11 decision 6 |
| Block and shortcode | built | F5 |
| Elementor widgets | later | from requests; the shortcode works there |
| WooCommerce: the model as a gallery image, or above, below or instead of the images | built: inside the gallery, mixed with the photos (mixing is paid there) | F2 |
| Full screen, zoom, poster, lazy loading | built | F2, F3 |
| Background colour, size, exposure, shadow, environment image | later | from requests; F4's defaults aim to look right without settings |
| Screenshot and download buttons | later | from requests |

## 5. Must never
1. Load any viewer JavaScript or CSS on a page without a model.
2. Replace, hide or reorder the store's gallery images.
3. Ship an update that changes how existing models render without a visual-regression check in CI (P6).
4. Fetch from a CDN or any outside service: everything is self-hosted.
5. Break the page when the viewer fails. Show the poster image and a plain "3D view unavailable" message instead.

## 6. Scope
**Free (v0.1, the MVP for the neighbour):**
- **F1 Attach:** on the product edit screen, add GLB (and glTF) models from the media library and place them in the gallery order. Upload MIME types allowed safely.
- **F2 Gallery:** model slides inside the WooCommerce gallery, mixed with images, each with a thumbnail and a poster. The viewer loads on first interaction (lazy).
- **F3 Full screen and toggle:** a full-screen view with orbit, zoom and reset; the Fullscreen API where it exists, and a full-viewport overlay on iPhone Safari. Images and models switch in one viewer.
- **F4 Faithful rendering:** PBR materials and textures from GLB, correct sRGB colour, tone mapping and environment lighting, so it looks like the CAD tool (P3).
- **F5 Anywhere:** a block (`performant/viewer-3d`, titled "3D Viewer"; the part of a block name after the slash must start with a letter, or WordPress's block parser won't read it) and a shortcode `[performant_3d_viewer]` for builders that don't render the WooCommerce gallery (Oxygen). Without `id`, on a single product page, the shortcode shows all of the current product's models from the "3D models" box, in the box's order, stacked; anywhere else it prints nothing (#67). The block with no model chosen does the same (#83).
- **F6 STL:** a default material, in v0.1 (decision 2; moves to v0.2 only if it slips).

**After v0.1, free** (Mike, 2026-12-16 19:09 Toronto, factory#486):
- **F7 OBJ:** shown in the viewer with no paid step, with its MTL file's colours and textures when they are in the media library, and F6's default material when they are not. A missing MTL or texture never breaks the viewer (Must never 5). `<model-viewer>` reads only glTF, so it is converted once at upload as STL is (F6), or loaded another way; its issue decides. Covered by the visual-regression check (Must never 3).

**Pro (later, candidates):** a model per variation; hotspots and annotations; STEP/IGES/FBX/3MF converted to GLB on upload (STEP files carry colours per part, not picture textures, so a converted one keeps its colours); poster renders for shop listings and social; downloadable source files gated behind purchase; analytics on model views.

## 7. Design
- Rendering: Google's `<model-viewer>` (bundles three.js), self-hosted, loaded only on product pages with a model, after first interaction.
- Components so far: `Formats` (the 3D MIME types), `Viewer` (one model's markup: poster, "View in 3D" button, hidden "3D view unavailable"; the "Full screen", "Exit full screen" and "Reset view" labels as `data-perf3d-*` attributes; enqueues `assets/js/loader.js` and `assets/css/viewer.css` only when it renders; the poster stays while the model loads; once it has loaded the box gets `is-loaded` and the poster is hidden (`visibility`, so the box keeps its size), and it shows again if the viewer fails (#142); once a viewer starts, the loader adds its "Full screen" and "Reset view" buttons (reset sets the page's `camera-orbit`, `camera-target` and `field-of-view` expressions again, so the camera goes back to its starting view) and adds `assets/js/fullscreen.js` once per page with the library: the Fullscreen API, the webkit-prefixed one, or else a full-viewport overlay `.perf3d-viewer--overlay` that holds the page still and keeps Tab inside (while it is open, an ancestor that would pin it to itself, through `transform`, `filter`, `perspective`, `backdrop-filter`, `will-change`, `contain` or `container-type`, such as a gallery slider's track or a theme's container, has those and its `transition` cleared, then put back as they were, without easing); if that file fails to load or full screen is refused, only the "Full screen" button is hidden; in a product gallery (a viewer inside `.perf3d-slide`, #16) full screen adds "Previous" and "Next" (their words are the slide's `data-perf3d-previous` and `data-perf3d-next`), the left and right arrow keys and a swipe on an image, which walk every `.woocommerce-product-gallery__image` in gallery order inside the same full-screen box: images as their `data-large_image`, another model's viewer moved in and put back on leaving; a model that fails there shows its poster and "3D view unavailable" and the buttons still work; the gallery and WooCommerce's lightbox are untouched; `<model-viewer>` attributes, `loading="eager"` among them since the element is created only when the visitor presses the button, pass through the `perf3d_viewer_attributes` filter), `Block` (registers `performant/viewer-3d` from `blocks/viewer-3d/block.json` on `init`; attributes `modelId`, `posterId`, `alt`; its `render.php` prints `Viewer::render()` inside the block wrapper; with `modelId` 0 it prints `Shortcode::current_product()` (the current product's models, as the shortcode without `id`; `posterId` and `alt` ignored) inside one block wrapper, so a block theme's Single Product template shows each product's models (#83); nothing when there is no model to show; `editor.js` is plain JS on the `wp.*` globals, shows a static preview and never loads `<model-viewer>`; no front-end script or style of its own). `Shortcode` (`[performant_3d_viewer id poster alt class]`; without `id`, or with `id="0"`, on a single product page (`is_singular( 'product' )`) whose current post (`get_the_ID()`) has models, one `Viewer` per model from `ProductModels::get()`, in the box's order, each with its own poster or the placeholder and the model's title as alt, `class` on each, `poster` and `alt` ignored; elsewhere `''` and nothing enqueued). `Admin\ProductPanel` (the "3D models" box on the classic product edit screen: add models from the media library, a poster and a position each, remove; saves through `ProductModels` on `woocommerce_process_product_meta`; `assets/js/admin-product.js` and `assets/css/admin-product.css` load on that screen only). `Gallery` (on a single product page whose product has models, and nowhere else, it filters `woocommerce_single_product_image_thumbnail_html` and prints one `div.woocommerce-product-gallery__image.perf3d-slide` per model before the image it precedes, with models past the last image, or after WooCommerce's placeholder when there are no images, at the end of `woocommerce_product_thumbnails`; each slide's `data-thumb` is the poster at `woocommerce_gallery_thumbnail` size or `assets/img/model-placeholder.svg`, and its poster `<img>` carries `data-src`, `data-large_image` and its size so the lightbox counts it and shows the poster; the images' HTML passes through unchanged). `Admin\SiteHealth` (Copy diagnostics, CORE C8, #54: in the admin only, on `debug_information`, a "Performant 3D Viewer" section in Tools → Site Health → Info, which core's "Copy site info to clipboard" copies, with no JavaScript of ours: the plugin version; the bundled model-viewer version from `assets/vendor/model-viewer/VERSION`; the home URL's scheme and host; WooCommerce active and its version; HPOS on or off; products with models and model attachments per format (GLB, glTF, STL), from two `COUNT` queries run only when the section is built, `0` when there are none; `perf3d_max_models` and `perf3d_upload_capability` only when a filter changes them; the active theme's name and whether it declares `wc-product-gallery-slider` and `wc-product-gallery-lightbox`. No product names, file names or other URLs). The library and its Draco and KTX2 decoders are vendored in `assets/vendor/model-viewer/`.
- Without WooCommerce (#51): `Plugin` registers `Gallery` and `Admin\ProductPanel` only when `class_exists( 'WooCommerce' )` at `plugins_loaded`; the shortcode works on any site, and `Uploads`' default capability falls back from `edit_products` to `upload_files` plus `edit_posts` (still through `perf3d_upload_capability`). Product meta stays when WooCommerce is deactivated.
- Gallery: hook WooCommerce's gallery markup (`woocommerce_single_product_image_thumbnail_html`, FlexSlider/PhotoSwipe) and add model slides. Theme and builder galleries that replace that markup get the block or shortcode, plus a documented compatibility list.
- Product models (`src/ProductModels.php`): one post meta, `_perf3d_models`, holds a product's models in display order as `id` (model attachment), `poster` (image attachment or 0) and `after` (how many of the store's images, main image first, come before it; past the end means last). At most 10 per product (filter `perf3d_max_models`). Reading leaves out models whose attachment is gone or not a model format; the store's images keep their order.
- Data: model attachments plus their order stored in product meta. No custom tables.
- Uploads (`src/Uploads.php`, formats in `src/Formats.php`): users with `edit_products` (filter `perf3d_upload_capability`) can upload `.glb` (`model/gltf-binary`), `.gltf` (`model/gltf+json`, self-contained, at most 10 MB) and `.stl` (`model/stl`, binary or ASCII). Each file is checked by its content; a mismatch is refused with core's file-type message, and a glTF that needs separate files or is too large is told to export as GLB.
- STL (`src/StlAttachments.php`, `src/StlToGlb.php`, `src/StlReader.php`): when an attachment of type `model/stl` gets its metadata (`wp_generate_attachment_metadata`, the upload request only), the STL is converted once, in plain PHP, to `<file name>.glb` beside it (a taken name gets `-1`, `-2`), written to a temporary name and renamed into place; its path relative to the uploads folder is the metadata's `perf3d_glb`. The GLB has one buffer of interleaved float32 `POSITION` (with `min`/`max`) and `NORMAL`, three vertices per triangle (the file's normal at unit length, or the triangle's own when the file's is zero or missing); one node rotated −90° about X (STL is Z-up, glTF Y-up); one material, `baseColorFactor` `[0.8, 0.8, 0.8, 1]`, `metallicFactor` 0, `roughnessFactor` 0.5, `doubleSided`. Units are unchanged and per-face colours are ignored. At most 2,000,000 triangles (filter `perf3d_stl_max_triangles`); the file is read twice in chunks, so peak memory stays a few MB. Over the limit or unreadable: no GLB, and `perf3d_glb_error` holds the cause. Deleting the attachment deletes the GLB; the STL is never changed. The viewer, the gallery and the shortcode show an STL as that GLB (`Viewer` uses `perf3d_glb`); an STL without one renders nothing. In the "3D models" box an STL row without a GLB shows `perf3d_glb_error` and "Convert again", or "Prepare for 3D view" when it was never converted (uploaded before the converter); the button posts to `admin-ajax.php` (`perf3d_convert_stl`, a nonce and `edit_products`) and generates the attachment's metadata again. A refused or failed request shows "Could not convert the file. Reload the page and try again." in an `aria-live` line beside the button, and the button is enabled again.
- Uninstall (`uninstall.php`, `src/Uninstaller.php`): on every site of a network (`get_sites()`, `switch_to_blog()`, restored in a `finally`; a failing site doesn't stop the others, and its error is thrown after the last), deletes `_perf3d_models` from every post (`delete_post_meta_by_key()`) and, for each `model/stl` attachment, the derived GLB and the `perf3d_glb` and `perf3d_glb_error` metadata keys. Every attachment and its file stays (SPEC §10).
- Plain PHP plus vanilla JS, same as cm (factory standards). Namespace `Performant\ThreeDViewer`, prefix `perf3d_`.

## 8. Performance budget
- Pages without a model: **0 bytes** of our JS or CSS, and +0 queries.
- Product page with a model, before interaction: only the poster image plus a small loader script (under about 10 KB gzip). The viewer bundle loads on first tap.
- A typical 5–10 MB GLB on a mid-range phone: interactive within about 3 s on 4G; no crash on pinch zoom (P4). The 3 s is measured, not gated, in CI (DECISIONS row 109): `tests/e2e/mobile-budget.spec.ts` prints it on every run, and the release checklist checks it on a real phone (`tests/manual/devices.md`, #130).

## 9. Compatibility and tests
- WordPress oldest-supported, most-common and newest (as cm); WooCommerce current and one back; HPOS on.
- HPOS and block checkout declared compatible, on the admin, AJAX, REST, WP-CLI and cron requests that read the declaration, not on a shopper's page: declaring makes WooCommerce build its feature list, one query on every page without a model (§8).
- Themes in e2e: Storefront, Twenty Twenty-Five (block theme), Astra; builders in a manual checklist at first: Oxygen (the neighbour), Elementor.
- Playwright: Chromium plus **WebKit** (iPhone Safari behaviour), at mobile and desktop sizes.
- **Visual regression:** fixed GLB test models (including a textured one) rendered to images and compared on every PR (Must never 3).

## 10. Privacy, security, install
- No outside connections, no tracking.
- Uploads: allow only GLB/glTF (and STL) MIME types, and only for users who can edit products.
- Uninstall removes our meta and options only, never the uploaded files (they're the store's media).

## 11. Decisions (Mike, 12-12; factory#319)

Approved with every recommendation accepted. Mike's framing: get it running as the simple end-to-end test of the factory; iterate on the neighbour's feedback in later versions.

1. **Name and slug:** "Performant 3D Viewer for WooCommerce", `performant-3d-viewer`.
2. **STL in v0.1:** yes (F6); moves to v0.2 only if it slips.
3. **Licence:** the plugin is GPLv2 or later; `<model-viewer>` (Apache-2.0) is bundled. Confirm wordpress.org accepts the bundled library before submission (a check, not a blocker for building).
4. **Pro repo:** later, when v0.1 ships. This repo is the free plugin only.
5. **The neighbour's site:** a lifetime licence and a case study with his OK. v0.1 tests with public sample models; his GLB files become fixtures later, with permission.
6. **Free and Pro, re-checked against the leader** (Mike, 2026-12-16 19:09 Toronto, factory#486): OBJ is free, after v0.1 (F7). AR gets a research note later, not a build.
7. **Textures from CAD tools** (Mike, 2026-12-16 19:10 Toronto, asking for the first user, who suggested STEP, IPT or F3D and "just needs one working file type"): that type is **GLB**, which carries its textures and is in v0.1. IPT and F3D are Autodesk's own formats with no open reader: not supported.
