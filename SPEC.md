# SPEC: Performant 3D Viewer (for WooCommerce)

| Field | Value |
| --- | --- |
| Slug | `performant-3d-viewer` |
| Status | approved (Mike, 12-12, factory#319) |
| Last updated | 2026-12-28 |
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
| STEP, FBX, 3MF and other CAD and mesh formats | Pro candidate (Mike, 2026-12-24, #186). He has said one working file type is enough for the first user: GLB, which is built | Pro candidates |
| AR: place the model in a room, on Android and iPhone | later: research first (Mike, 12-16); iPhone needs a second file format (USDZ) | §11 decision 6 |
| Block and shortcode | built | F5 |
| Elementor widgets | later | from requests; the shortcode works there |
| WooCommerce: the model as a gallery image, or above, below or instead of the images | built: inside the gallery, mixed with the photos (mixing is paid there) | F2 |
| Full screen, zoom, poster, lazy loading | built | F2, F3 |
| Background colour, size, exposure, shadow, environment image | later | from requests; F4's defaults aim to look right without settings |
| Screenshot and download buttons | later | from requests |

**v0.2 parity** (Mike, 2026-12-25 10:50 Toronto, issue #199: turn the later rows into the next version now). Each later row above has a row here; the v0.1 rows are unchanged. Written in §12.

| Their free version | Ours, v0.2 | Where |
| --- | --- | --- |
| OBJ | **v0.2**, free | F7 (details in §12) |
| AR: place the model in a room | **not in v0.2**: needs a decision from Mike (§12, Not in v0.2) | §12 |
| Elementor widgets | **v0.2**: a "Performant 3D Viewer" widget, only when Elementor is active | F12 |
| Background colour, exposure, shadow | **v0.2**, per model, with shortcode and block overrides | F8 |
| Environment image | **v0.2**, one image from the media library per model | F9 |
| Size | **v0.2**, a height or aspect ratio per model | F10 |
| Screenshot button | **v0.2** | F11 |
| Download button | **not in v0.2**: needs a decision from Mike (§12, Not in v0.2) | §12 |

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
- Components so far: `Formats` (the 3D MIME types), `Viewer` (one model's markup: poster, "View in 3D" button, hidden "3D view unavailable"; the "Full screen", "Exit full screen" and "Reset view" labels as `data-perf3d-*` attributes; enqueues `assets/js/loader.js` and `assets/css/viewer.css` only when it renders; the poster stays while the model loads; once it has loaded the box gets `is-loaded` and the poster is hidden (`visibility`, so the box keeps its size), and it shows again if the viewer fails (#142); once a viewer starts, the loader adds its "Full screen" and "Reset view" buttons (reset sets the page's `camera-orbit`, `camera-target` and `field-of-view` expressions again, so the camera goes back to its starting view) and adds `assets/js/fullscreen.js` once per page with the library: the Fullscreen API, the webkit-prefixed one, or else a full-viewport overlay `.perf3d-viewer--overlay` that holds the page still and keeps Tab inside (while it is open, an ancestor that would pin it to itself, through `transform`, `filter`, `perspective`, `backdrop-filter`, `will-change`, `contain` or `container-type`, such as a gallery slider's track or a theme's container, has those and its `transition` cleared, then put back as they were, without easing); if that file fails to load or full screen is refused, only the "Full screen" button is hidden; in a product gallery (a viewer inside `.perf3d-slide`, #16) full screen adds "Previous" and "Next" (their words are the slide's `data-perf3d-previous` and `data-perf3d-next`), the left and right arrow keys and a swipe on an image, which walk every `.woocommerce-product-gallery__image` in gallery order inside the same full-screen box: images as their `data-large_image`, another model's viewer moved in and put back on leaving; a model that fails there shows its poster and "3D view unavailable" and the buttons still work; the gallery and WooCommerce's lightbox are untouched; `<model-viewer>` attributes, `loading="eager"` among them since the element is created only when the visitor presses the button, pass through the `perf3d_viewer_attributes` filter), `Block` (registers `performant/viewer-3d` from `blocks/viewer-3d/block.json` on `init`; attributes `modelId`, `posterId`, `alt`; its `render.php` prints `Viewer::render()` inside the block wrapper; with `modelId` 0 it prints `Shortcode::current_product()` (the current product's models, as the shortcode without `id`; `posterId` and `alt` ignored) inside one block wrapper, so a block theme's Single Product template shows each product's models (#83); nothing when there is no model to show; `editor.js` is plain JS on the `wp.*` globals, shows a static preview and never loads `<model-viewer>`; no front-end script or style of its own). `Shortcode` (`[performant_3d_viewer id poster alt class]`; without `id`, or with `id="0"`, on a single product page (`is_singular( 'product' )`) whose current post (`get_the_ID()`) has models, one `Viewer` per model from `ProductModels::get()`, in the box's order, each with its own poster or the placeholder and the model's title as alt, `class` on each, `poster` and `alt` ignored; elsewhere `''` and nothing enqueued). `Admin\ProductPanel` (with `Admin\LookFields` for a row's "Look" fields and `Admin\ConvertStatus` for the conversion line; the "3D models" box on the classic product edit screen: add models from the media library, a poster and a position each, remove; an STL or OBJ row shows its conversion state, and an OBJ whose MTL or texture is not in the media library shows the missing-file line of F7; saves through `ProductModels` on `woocommerce_process_product_meta`; `assets/js/admin-product.js` and `assets/css/admin-product.css` load on that screen only). `Gallery` (on a single product page whose product has models, and nowhere else, it filters `woocommerce_single_product_image_thumbnail_html` and prints one `div.woocommerce-product-gallery__image.perf3d-slide` per model before the image it precedes, with models past the last image, or after WooCommerce's placeholder when there are no images, at the end of `woocommerce_product_thumbnails`; each slide's `data-thumb` is the poster at `woocommerce_gallery_thumbnail` size or `assets/img/model-placeholder.svg`, and its poster `<img>` carries `data-src`, `data-large_image` and its size so the lightbox counts it and shows the poster; the images' HTML passes through unchanged). `Admin\SiteHealth` (Copy diagnostics, CORE C8, #54: in the admin only, on `debug_information`, a "Performant 3D Viewer" section in Tools → Site Health → Info, which core's "Copy site info to clipboard" copies, with no JavaScript of ours: the plugin version; the bundled model-viewer version from `assets/vendor/model-viewer/VERSION`; the home URL's scheme and host; WooCommerce active and its version; HPOS on or off; products with models and model attachments per format (GLB, glTF, STL), from two `COUNT` queries run only when the section is built, `0` when there are none; `perf3d_max_models` and `perf3d_upload_capability` only when a filter changes them; the active theme's name and whether it declares `wc-product-gallery-slider` and `wc-product-gallery-lightbox`. No product names, file names or other URLs). The library and its Draco and KTX2 decoders are vendored in `assets/vendor/model-viewer/`.
- **v0.2 components** (Mike, 2026-12-25; the full text of each feature is in §12): `ObjAttachments`, `ObjToGlb` (with `ObjMaterials` for the materials and `ObjVertices` for the vertex packing, split out in #221), `ObjReader` and `MtlReader` (F7, as the STL trio and `StlReader`); `Appearance` (F8 to F10: reads and cleans a model's look settings and turns them into `<model-viewer>` attributes through `perf3d_viewer_attributes`); `assets/js/screenshot.js` (F11, added by the loader once per page, as `fullscreen.js`); `Elementor\Registrar` and `Elementor\ViewerWidget` (F12, loaded only when Elementor is active). `Formats` gains `.obj` and `.mtl`; `Admin\ProductPanel`, `Viewer`, `Shortcode`, `Block` and `Admin\SiteHealth` gain the fields and lines named in §12.
- Without WooCommerce (#51): `Plugin` registers `Gallery` and `Admin\ProductPanel` only when `class_exists( 'WooCommerce' )` at `plugins_loaded`; the shortcode works on any site, and `Uploads`' default capability falls back from `edit_products` to `upload_files` plus `edit_posts` (still through `perf3d_upload_capability`). Product meta stays when WooCommerce is deactivated.
- Gallery: hook WooCommerce's gallery markup (`woocommerce_single_product_image_thumbnail_html`, FlexSlider/PhotoSwipe) and add model slides. Theme and builder galleries that replace that markup get the block or shortcode, plus a documented compatibility list.
- Product models (`src/ProductModels.php`): one post meta, `_perf3d_models`, holds a product's models in display order as `id` (model attachment), `poster` (image attachment or 0) and `after` (how many of the store's images, main image first, come before it; past the end means last). At most 10 per product (filter `perf3d_max_models`). Reading leaves out models whose attachment is gone or not a model format; the store's images keep their order.
- Data: model attachments plus their order stored in product meta. No custom tables.
- Uploads (`src/Uploads.php`, formats in `src/Formats.php`): users with `edit_products` (filter `perf3d_upload_capability`) can upload `.glb` (`model/gltf-binary`), `.gltf` (`model/gltf+json`, self-contained, at most 10 MB) and `.stl` (`model/stl`, binary or ASCII). Each file is checked by its content; a mismatch is refused with core's file-type message, and a glTF that needs separate files or is too large is told to export as GLB.
- Shared GLB file helpers (`src/GlbFiles.php`, #210): a free `.glb` name, a path relative to uploads, and deleting an attachment's GLB; `StlAttachments` and `ObjAttachments` both call it.
- STL (`src/StlAttachments.php`, `src/StlToGlb.php`, `src/StlReader.php`): when an attachment of type `model/stl` gets its metadata (`wp_generate_attachment_metadata`, the upload request only), the STL is converted once, in plain PHP, to `<file name>.glb` beside it (a taken name gets `-1`, `-2`), written to a temporary name and renamed into place; its path relative to the uploads folder is the metadata's `perf3d_glb`. The GLB has one buffer of interleaved float32 `POSITION` (with `min`/`max`) and `NORMAL`, three vertices per triangle (the file's normal at unit length, or the triangle's own when the file's is zero or missing); one node rotated −90° about X (STL is Z-up, glTF Y-up); one material, `baseColorFactor` `[0.8, 0.8, 0.8, 1]`, `metallicFactor` 0, `roughnessFactor` 0.5, `doubleSided`. Units are unchanged and per-face colours are ignored. At most 2,000,000 triangles (filter `perf3d_stl_max_triangles`); the file is read twice in chunks, so peak memory stays a few MB. Over the limit or unreadable: no GLB, and `perf3d_glb_error` holds the cause. Deleting the attachment deletes the GLB; the STL is never changed. The viewer, the gallery and the shortcode show an STL as that GLB (`Viewer` uses `perf3d_glb`); an STL without one renders nothing. In the "3D models" box an STL row without a GLB shows `perf3d_glb_error` and "Convert again", or "Prepare for 3D view" when it was never converted (uploaded before the converter); the button posts to `admin-ajax.php` (`perf3d_convert_stl`, a nonce and `edit_products`) and generates the attachment's metadata again. A refused or failed request shows "Could not convert the file. Reload the page and try again." in an `aria-live` line beside the button, and the button is enabled again.
- Uninstall (`uninstall.php`, `src/Uninstaller.php`): on every site of a network (`get_sites()`, `switch_to_blog()`, restored in a `finally`; a failing site doesn't stop the others, and its error is thrown after the last), deletes `_perf3d_models` from every post (`delete_post_meta_by_key()`) and, for each `model/stl` or `model/obj` attachment, the derived GLB and the `perf3d_glb`, `perf3d_glb_error` and `perf3d_obj_missing` metadata keys (a GLB already gone is not an error; the keys still go). Every attachment and its file stays (SPEC §10): the OBJ, its MTL and its images too.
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
- Uploads: allow only GLB/glTF, STL, OBJ and MTL (as a companion to OBJ) file types, and only for users who can edit products.
- Uninstall removes our product meta (`_perf3d_models`), the attachment meta keys `perf3d_glb`, `perf3d_glb_error` and `perf3d_obj_missing`, and the GLBs made from STL and OBJ files, never the uploaded files (they're the store's media). The plugin stores no options, custom tables, transients or scheduled events (see docs/ROLLBACK.md).

## 11. Decisions (Mike, 12-12; factory#319)

Approved with every recommendation accepted. Mike's framing: get it running as the simple end-to-end test of the factory; iterate on the neighbour's feedback in later versions.

1. **Name and slug:** "Performant 3D Viewer for WooCommerce", `performant-3d-viewer`.
2. **STL in v0.1:** yes (F6); moves to v0.2 only if it slips.
3. **Licence:** the plugin is GPLv2 or later; `<model-viewer>` (Apache-2.0) is bundled. Confirm wordpress.org accepts the bundled library before submission (a check, not a blocker for building).
4. **Pro repo:** later, when v0.1 ships. This repo is the free plugin only.
5. **The neighbour's site:** a lifetime licence and a case study with his OK. v0.1 tests with public sample models; his GLB files become fixtures later, with permission.
6. **Free and Pro, re-checked against the leader** (Mike, 2026-12-16 19:09 Toronto, factory#486): OBJ is free, after v0.1 (F7). AR gets a research note later, not a build.
7. **Textures from CAD tools** (Mike, 2026-12-16 19:10 Toronto, asking for the first user, who suggested STEP, IPT or F3D and "just needs one working file type"): that type is **GLB**, which carries its textures and is in v0.1. IPT and F3D are Autodesk's own formats with no open reader: not supported.

## 12. v0.2 (Mike, 2026-12-25 10:50 Toronto, issue #199)

The second version is written from every **later** line above. It does not wait for the first release (Mike, 12-25): its issues may be taken as soon as this merges. v0.1 text above is unchanged; F-numbers continue (F8 to F12; F7 is the OBJ line in §6). Every feature below follows the same rules as v0.1: Must never (§5) holds, nothing is fetched from outside the site, there is no new Composer or npm dependency, and no new personal data is stored. v0.2 needs no change to `uninstall.php`: every new setting lives in `_perf3d_models`, which the uninstaller already deletes (§7 Uninstall), and `uninstall.php` is not changed. Provisional (planner, 2026-12-26, #214): uninstall removes an OBJ's derived GLB as STL's; Mike reviews at the release gate.

> Settings are per model, not site-wide, so no option is added. A site-wide default would need an option and an uninstall change: not in v0.2 (see Decisions for Mike in the PR).

### F7 OBJ (free, v0.2)
- **What:** an `.obj` (`model/obj`, with the MIME check of its content: text lines starting `v `, `vn `, `vt `, `f `, `#`, `o `, `g `, `usemtl `, `mtllib `) uploads for users with the upload capability (§7 Uploads) and shows in the viewer, the gallery, the shortcode and the block as its converted GLB. The `.mtl` is allowed as `text/plain`-checked `model/mtl` and only as a companion in the media library.
- **Conversion:** at upload, once, in plain PHP, as STL (`wp_generate_attachment_metadata`, the upload request only), to `<file name>.glb` beside it; metadata `perf3d_glb` and `perf3d_glb_error`. Triangles and polygons (fan-triangulated) with positions, normals (computed per face when missing) and UVs; one material per `usemtl` name. Colours and textures come from the `mtllib` file when a media-library `.mtl` with that file name exists, and its `Kd` (base colour), `d`/`Tr` (opacity) and `map_Kd` (image, by file name from the media library, embedded in the GLB as it is) are read; every other material line is ignored. When there is no MTL, or a material or image is missing, that part uses F6's default material. The −90° X rotation that STL gets is not applied: OBJ is read as Y-up, as glTF is. Limit 2,000,000 triangles (filter `perf3d_obj_max_triangles`); the texture images together at most 32 MB (filter `perf3d_obj_max_texture_bytes`). The MTL and each texture are found by the attached file's base name (case-sensitive; for an image, also the name with `-scaled` before the extension, WordPress's big-image copy). When several attachments match, the newest by upload date, then the highest ID, is used. The names not found are kept in the metadata `perf3d_obj_missing`, cleared by the next conversion.
- **Empty:** an OBJ with no faces: no GLB, `perf3d_glb_error` says "The file has no faces."
- **Error:** over a limit, unreadable, or a missing MTL or texture: a missing MTL or texture never fails the conversion: that part uses the default material, and the box shows "Shown with the default material: <names> is not in the media library." with "Convert again". An over-limit or unreadable file leaves no GLB and shows the cause and "Convert again" in the "3D models" box (as STL); the texture limit's cause is "The OBJ's texture images are larger than <size> together". The page shows the poster and "3D view unavailable" (Must never 5).
- **Permission:** as STL: `edit_products`, through `perf3d_upload_capability`; the convert request needs a nonce.
- **Given, when, then:**
  - Given a valid OBJ with an MTL and a texture in the media library, when it is uploaded and added to a product, then the gallery shows it with the MTL's colours and the texture.
  - Given an OBJ whose MTL is not in the media library, when it is shown, then it uses the default material and the page works.
  - Given an OBJ with zero faces, when it is uploaded, then no GLB is made and the box shows the cause.
  - Given an OBJ over the triangle limit, when it is uploaded, then no GLB is made and the box shows "Convert again".
  - Given the attachment is deleted, when WordPress removes it, then its GLB is removed and the OBJ, MTL and textures of the store are not changed.
- **Tests:** unit: `ObjReader` (v, vn, vt, f with `v`, `v/vt`, `v//vn`, `v/vt/vn`, negative indices, quads), `MtlReader` (Kd, d, Tr, map_Kd; unknown lines ignored), `ObjToGlb` output checked as a valid GLB header, accessor counts and materials; the limits; a text file that only looks like OBJ is refused. Integration: upload converts; delete removes the GLB; missing MTL gives the default material. e2e: an OBJ product page renders it (Chromium and WebKit). Visual regression: a fixed OBJ with an MTL and a texture (Must never 3).
- **Budget:** none on page load: the conversion is at upload only.

### F8 Appearance: background, exposure, shadow (free, v0.2)
- **What:** per model, in the "3D models" box: background colour (a colour picker, or "Transparent", the default), exposure (0.2 to 3, default 1) and shadow intensity (0 to 2, default 0, no shadow). Stored as `bg`, `exposure` and `shadow` on the model's `_perf3d_models` entry. `Appearance` turns them into `background-color` (a style on the viewer box, so the poster and the viewer match), `exposure` and `shadow-intensity`. The shortcode (`bg`, `exposure`, `shadow`, for a model with `id`) and the block (same three attributes) override the stored value. F4's defaults are used when nothing is set; an old entry without these keys renders exactly as in v0.1 (Must never 3).
- **Empty:** nothing set: no attributes added, v0.1 output byte for byte.
- **Error:** a colour that is not `#rgb`, `#rrggbb` or `transparent`, or a number out of range or not numeric, is dropped on save (the default is used) and the box shows "Not saved: <field> was not valid." in an `aria-live` line. A bad shortcode value is ignored.
- **Permission:** those who can edit the product (`edit_products`); the save checks the nonce already used by the box.
- **Given, when, then:**
  - Given a model with a background colour set, when the product page loads, then the poster box and the viewer have that colour.
  - Given exposure 1.5 and shadow 1, when the viewer starts, then `<model-viewer>` has `exposure="1.5"` and `shadow-intensity="1"`.
  - Given a shortcode `bg="#ffffff"`, when it is printed with a stored colour, then the shortcode's colour wins.
  - Given exposure `9`, when saved, then it is not stored and the box says so.
  - Given an entry saved by v0.1, when it is shown, then its HTML is the same as before.
- **Tests:** unit: `Appearance` cleaning (valid, invalid, clamped, missing); attribute output. Integration: save and reload through `ProductPanel`; the shortcode and block overrides; the HTML of an entry without the keys is unchanged. e2e: set a colour in the box, see it on the product page.
- **Budget:** none on page load: attributes on markup that exists already; no extra query (the keys sit in the same meta read).

### F9 Environment image (free, v0.2)
- **What:** per model, one image from the media library (JPG, PNG or WebP; HDR and EXR files are not allowed, because no new upload type is added) as the lighting and reflections (`environment-image`, and `skybox-image` is not set, so the background stays F8's). Stored as `env` (attachment id). The default is `<model-viewer>`'s neutral lighting from F4.
- **Empty:** no image chosen: F4's lighting, as v0.1.
- **Error:** the attachment is gone, or is not an image: ignored when reading, and the box shows "The environment image is missing." with "Remove". An image that cannot load in the browser: the viewer keeps F4's lighting and the page works (Must never 5).
- **Permission:** as F8.
- **Given, when, then:**
  - Given a model with an environment image, when the viewer starts, then `environment-image` is that image's URL from the site.
  - Given the image was deleted from the media library, when the page loads, then the model shows with default lighting and the box shows the notice.
  - Given the image is a PDF, when saving, then it is refused.
  - Given no image, when the product page loads, then there is no `environment-image` attribute.
- **Tests:** unit: validation of the attachment type; reading drops a gone attachment. Integration: attribute output; save and reload. e2e: the viewer starts with the attribute; a missing image does not break it.
- **Budget:** the image is requested only when the viewer starts, never before interaction (§8); a note in the box says to keep it under 1 MB (not enforced).

### F10 Size (free, v0.2)
- **What:** per model, a height (`px`, 100 to 2000) or an aspect ratio (`1:1`, `4:3`, `16:9`, `3:4`), one of the two, default as v0.1. Stored as `height` or `ratio` on the entry. In the gallery the slide keeps the gallery's own box (§7 Gallery) and size applies to the shortcode, the block and a model that is not in the gallery; the gallery's images are never resized (Must never 2).
- **Empty:** nothing set: v0.1 size.
- **Error:** a height out of range or a ratio not in the list is dropped on save with a message, as F8.
- **Permission:** as F8.
- **Given, when, then:**
  - Given a height of 500 on a shortcode model, when the page loads, then its box is 500 px high before the viewer starts, so the layout does not move.
  - Given ratio `16:9`, when the page loads, then the box has that ratio at any width.
  - Given a model in the gallery with a size set, when the gallery shows it, then the gallery's size is used.
  - Given height `5`, when saved, then it is refused.
- **Tests:** unit: cleaning. Integration: CSS on the box (an inline `style` with `--perf3d-height` or `aspect-ratio`); the gallery slide unchanged. e2e: no layout shift when the viewer starts (CLS 0 in the poster-to-viewer step).
- **Budget:** none: an inline style on the existing box.

### F11 Screenshot button (free, v0.2)
- **What:** once a viewer has started, a "Screenshot" button beside "Full screen" and "Reset view" (its label is the `data-perf3d-screenshot` attribute, so it is translatable). It saves the current view as a PNG file in the visitor's browser with `<model-viewer>`'s `toBlob`, named after the model's title; nothing is sent to the site or anywhere else. Its code is `assets/js/screenshot.js`, added by the loader once per page with the library, as `fullscreen.js`. It is off per model when the box's "Show the screenshot button" is unticked; default on. In full screen the button stays.
- **Empty:** the model has not loaded or failed: no button.
- **Error:** if `screenshot.js` fails to load or the browser refuses to make the image (a canvas that cannot be read), only this button is hidden or shows "Could not save the screenshot." in an `aria-live` line; the viewer, full screen and reset work.
- **Permission:** none for visitors (it makes a file on their own device); the box's setting needs `edit_products`.
- **Given, when, then:**
  - Given a loaded viewer, when the visitor presses "Screenshot", then a PNG of the current view downloads.
  - Given a model that failed to load, when the page shows the poster, then there is no button.
  - Given the setting is off, when the page loads, then no button is added.
  - Given iPhone Safari, when the visitor presses it, then it saves or opens the PNG, or the error line is shown; the page works.
- **Tests:** unit (JS): the file name made from a title; the error path. e2e: press the button in Chromium and WebKit and receive a PNG, with a viewer, in the gallery and in full screen; no button on a failed model.
- **Budget:** `screenshot.js` loads with the library on first interaction, never before; the loader (§8, under about 10 KB gzip) gains no more than 0.2 KB, only the label attribute and the call that adds the script.

### F12 Elementor widget (free, v0.2)
- **What:** a widget "Performant 3D Viewer" in Elementor, the same as the shortcode's controls: choose a model from the media library, a poster, alt text, and F8 to F11's settings as overrides. It is registered only when Elementor is active (`did_action( 'elementor/loaded' )`), and prints `Viewer::render()`, so the loader and styles load only when it renders (Must never 1). With no model chosen, it prints the current product's models on a single product page, as the shortcode does (F5), and nothing elsewhere. The shortcode keeps working in Elementor.
- **Empty:** no model chosen away from a product page: nothing in the page; in Elementor's editor a placeholder "Choose a 3D model" that loads no viewer.
- **Error:** if Elementor's version lacks the hook the widget needs, the widget is not registered, no notice is shown to visitors, and Copy diagnostics (`Admin\SiteHealth`, §7) says "Elementor widget: not available". The page never breaks.
- **Permission:** whoever Elementor lets edit the page; the widget adds no capability of its own.
- **Given, when, then:**
  - Given Elementor is active, when an editor adds the widget and chooses a model, then the front end shows the viewer with F5's behaviour.
  - Given Elementor is not active, when the plugin loads, then no Elementor code is loaded.
  - Given a page with the widget but no model chosen away from a product, when it is viewed, then nothing is printed and nothing is enqueued.
  - Given a page without our widget, when it is viewed with Elementor active, then 0 bytes of our JS or CSS load (§8).
- **Tests:** unit: the registrar does nothing without Elementor. Integration (Elementor not installed in CI, with a stub of its base classes under `tests/phpunit/stubs/`): registration and `render()` output equals the shortcode's. Manual checklist (§9, Elementor): add the widget, view the page. Open question below.
- **Budget:** pages without the widget or any model: 0 bytes, +0 queries. The registrar runs only on `elementor/widgets/register`.

### Not in v0.2
These are not written as features, because each needs Mike (see Decisions for Mike in the PR #199 description). Nothing here is built.
- **AR** (Android and iPhone): needs research first (§11 decision 6), a second file format (USDZ) for iPhone, and may hand the model to an outside viewer app on the visitor's phone. A research note, not a build.
- **Download button:** the visitor would download the model file: next to the Pro candidate "downloadable source files gated behind purchase", so it moves between free and Pro.
- Provisional (planner, 2026-12-26, #214): uninstall removes an OBJ's derived GLB as STL's; Mike reviews at the release gate.
- **Site-wide defaults for F8 to F11:** need an option and a change to uninstall.

### Open questions
- ~~Which Elementor versions to support, and the exact hook and base class names (F12)~~ Answered (#234, from the developer's knowledge of Elementor's API, not read from its docs in that run; the release checklist's Elementor step in `tests/manual/builders.md` confirms it on a real site): Elementor 3.5.0 or newer, the version that added the `elementor/widgets/register` action and `Widgets_Manager::register()` (older versions use the deprecated `widgets_registered`, which we do not support). The widget extends `\Elementor\Widget_Base` (`get_name`, `get_title`, `get_icon`, `get_categories`, `register_controls`, `render`), registered after `did_action( 'elementor/loaded' )`. Below 3.5.0 the widget is not registered and Copy diagnostics says "Elementor widget: not available". The F8 to F11 overrides are the next issue.
- Whether `<model-viewer>`'s `toBlob` gives a usable PNG on iPhone Safari (F11): the F11 issue checks it on a real phone (`tests/manual/devices.md`).
- Whether the competitor's free version has a different set of size options than F10's: SPEC §4 does not say, and we have not looked since 2026-12-16.
