# Release read: v0.1 against SPEC

Commit read: `fc759e9` (main, 2026-12-25). Issue #195.

## What was read

All of `src/` for the security look (`Admin/ProductPanel`, `Uploads`, `StlAttachments`, `ProductModels`, `Viewer`, `Shortcode`, `Uninstaller`), plus `uninstall.php`, `blocks/viewer-3d/render.php` and `assets/js/loader.js` (the failure path). Not read line by line: `StlToGlb`, `StlReader`, `Gallery`, `Block`, `Admin/SiteHealth`, `Plugin`, `Requirements`, `fullscreen.js`, `admin-product.js`, `editor.js` (see "Not checked").

## Security look

| Entry point | Capability | Nonce | Input | Output / SQL |
| --- | --- | --- | --- | --- |
| Product box save (`ProductPanel::save`, on `woocommerce_process_product_meta`) | `edit_post` checked, and WooCommerce's own nonce and capability check run first | WooCommerce's `woocommerce_meta_nonce` | `ProductModels::set()` keeps integers only, checks the attachment is a model type and the poster is an image, caps the count | No SQL of ours |
| `admin-ajax.php?action=perf3d_convert_stl` | `edit_products` | `perf3d_convert_stl`, verified | `absint`, must be a `model/stl` attachment with a file | JSON of the stored error string only |
| Upload filters (`Uploads`) | `edit_products` (`upload_files` + `edit_posts` without WooCommerce), filterable | Core's upload nonce | Content checked: GLB header and length, STL size or `solid`/`facet`, glTF JSON version, external URIs refused, 10 MB cap | n/a |
| Shortcode and block | none needed (output only) | none | `absint` on ids, class names through `sanitize_html_class`, `esc_attr`, `esc_url`, `esc_html` on every printed value | No SQL |
| `Admin/SiteHealth` | admin only | n/a | n/a | Two `COUNT` queries (not read for `prepare()` in this pass) |
| `Uninstaller` | runs only from `uninstall.php` (`WP_UNINSTALL_PLUGIN`) | n/a | n/a | Core functions only; multisite loop restores the blog in `finally` |

No WP-CLI command and no REST route exist in the plugin.

Noted, not changed:

- `ProductPanel::convert_posted()` checks `edit_products` but not `edit_post` on the posted attachment, so any user with `edit_products` can ask for any STL attachment to be converted again, including one uploaded by someone else. The effect is limited to regenerating that attachment's GLB (the STL is never changed), so it was left alone.
- On a product with no images, WooCommerce's blank placeholder is the first slide and the models follow it (this is what SPEC §7 says). It looks empty to a shopper; the box in the admin does not say so.
- The box offers "After image N" counting the main image plus every gallery id, even when the same image id is listed twice. Seen only because the dev site reused one image for both.

## "Must never" (SPEC §5)

| # | Proof |
| --- | --- |
| 1. No viewer JS or CSS without a model | Seen: `/shop/` (logged in) has no `<script>` or `<link>` from the plugin. `tests/e2e/smoke.spec.ts`, `tests/e2e/mobile-budget.spec.ts`. `Viewer::enqueue()` is called only from `Viewer::render()` after the model URL resolves. |
| 2. Gallery images not replaced, hidden or reordered | Seen: image, then model, then model, with the image first on the dev product. `tests/phpunit/GalleryTest.php`, `tests/e2e/gallery.spec.ts`. |
| 3. Visual-regression check | `tests/e2e/visual.spec.ts` (not run here, see "Not checked"). |
| 4. No outside fetch | Read: no remote URL in `src/` or `assets/js/`; the library and decoders are in `assets/vendor/model-viewer/`. Seen: the only network error in the console was the admin-bar avatar. |
| 5. Viewer failure shows poster and message | Seen, at 1280 and 390 px, because the sandbox browser has no WebGL: the poster stayed and "3D view unavailable" showed, the button went away. `tests/e2e/viewer-failure.spec.ts`. |

## Parity table, v0.1 rows (SPEC §4)

| Row | Proof |
| --- | --- |
| GLB, glTF with Draco and KTX2 | `tests/fixtures/models/` holds plain, Draco and KTX2 files; `tests/e2e/viewer.spec.ts`, `tests/e2e/visual.spec.ts`. Seen by hand: a GLB uploaded, attached, and its slide and button shown. The model itself was not rendered (no WebGL). |
| STL (panel, gallery, shortcode, block) | Seen: `ChamferCube.stl` uploaded; a `.stl.glb` was made beside it and `perf3d_glb` set; its slide showed. `tests/phpunit/StlAttachmentsTest.php`, `StlToGlbTest.php`, `tests/e2e/stl.spec.ts`. |
| Block and shortcode | Seen: `do_shortcode( '[performant_3d_viewer id="12"]' )` and `do_blocks` of `performant/viewer-3d` with `modelId` 11 both printed a viewer. `tests/phpunit/ShortcodeTest.php`, `BlockTest.php`, `tests/e2e/block.spec.ts`, `shortcode-product.spec.ts`. |
| WooCommerce gallery, models mixed with images | Seen at 1280 and 390 px. `tests/phpunit/GalleryTest.php`, `tests/e2e/gallery.spec.ts`. |
| Full screen, zoom, poster, lazy loading | Poster and lazy start seen (nothing but the loader script before the button is pressed). Full screen and zoom not seen (no WebGL). `tests/e2e/fullscreen.spec.ts`, `fullscreen-gallery.spec.ts`, `slide-fullscreen.spec.ts`. |

## Used by hand

Dev site (WooCommerce 11.4.1, Twenty Twenty-Five), Chromium through the dev tools, one product, "Walnut desk lamp". Screenshots were taken and looked at; they are not committed.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Active on the stack. | n/a |
| Upload a GLB and an STL | Both were added with WP-CLI's media handler (the same upload filters), not through the media-library screen, so that screen was not used. | n/a |
| Product page, model slides | Image, "View in 3D" button over a poster, thumbnails with a cube for models. Nothing moved while loading. No horizontal scroll. | Same, one column; slide 342 px square, button centred, no horizontal scroll. |
| Start the viewer | Not possible: the sandbox browser has no WebGL (`getContext('webgl')` returned null). | Same. |
| Viewer failure | Poster kept, "3D view unavailable" in a white bar at the foot of the slide, button hidden. | Same, bar fits the width. |
| "3D models" box on the edit screen | Rows show file name, position, poster and remove; add button and help text. | Same, stacked; no horizontal scroll. |
| Change a position and press Update | Saved: `_perf3d_models` held `after: 0` for the first model afterwards. | Position changed at this width, saved at 1280. |
| Page without a model (`/shop/`) | No plugin script or style. | Not opened. |
| Deactivate, then `wp plugin uninstall performant-3d-viewer --skip-delete` | `_perf3d_models` rows 0; the three attachments stay; the STL stays; the derived GLB was deleted. | n/a |

Product with no images, first try: the blank WooCommerce placeholder was the first slide and, at 390 px, the model slides sat below the page in the slider's track until images were added. Not examined further.

## Not checked

- A model rendered, orbit, zoom, reset, full screen (also on iPhone): no WebGL in the sandbox browser. `tests/manual/devices.md` covers it for a real phone.
- The Add 3D model button and the media frame, "Convert again" and "Prepare for 3D view" in the browser, and the Site Health screen (it registers only in the admin; WP-CLI returned nothing).
- Multisite uninstall and the multisite security look beyond reading `Uninstaller`.
- Other themes (Storefront, Astra), WebKit, Oxygen and Elementor.
- Creating new images in the sandbox failed with "Allowed memory size exhausted" in WP-CLI, also with our plugin skipped, so the product's images are WooCommerce's placeholder reused.
- `bin/check --full` (visual regression, Plugin Check and all Playwright specs). `bin/check --gate` is run for the pull request.
- The competitor's page was not re-read (SPEC §4 asks for that before release).
