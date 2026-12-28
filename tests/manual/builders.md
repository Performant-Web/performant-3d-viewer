# Builders: the release checklist for Oxygen and Elementor

Phones: see [`devices.md`](devices.md).

Before each release, a person runs these steps on a real site, once with Oxygen and once with Elementor (SPEC §9: "builders in a manual checklist at first"; factory QUALITY §7). Each builder takes about 15 minutes. Automated builder tests come later, once this checklist has run twice. Other builders (Avada, Salient, Flatsome) are added when a user reports them.

Use the store's own Oxygen and Elementor Pro licences. Free Elementor covers steps 3, 5, 6 and 7. Steps 2 and 4 need Elementor Pro's WooCommerce widgets.

## Results

Add a row for each run, newest first. Post the filled-in steps as a checklist comment on the release PR, and open an issue for each failed step.

| Date | Plugin version | Builder and version | WordPress | WooCommerce | Theme | Result | Run by |
|---|---|---|---|---|---|---|---|
| 2026-12-13 | 0.1.0 (main, 7109535) | Elementor 4.4.3 (free) | 7.2 | 11.3.2 | Ipsum 1.0 (dev stack's block theme) | Steps 3, 5 and 6 pass. Steps 1, 2, 4 and 7 not run (no Pro licence; #15 not merged). | Cloud agent, #29 |

Notes from that run:

- The site's PHP `memory_limit` was 128M. With Elementor 4.4.3 and WooCommerce both active, WP-CLI ran out of memory even with our plugin turned off. We raised `WP_MEMORY_LIMIT` to 256M to finish the run. Peak use was about 141 MB.
- Elementor loads Roboto from `fonts.googleapis.com` by default. That request is Elementor's, not ours. When you check for outside requests (SPEC §5.4), look only at URLs containing `/performant-3d-viewer/`.

## Before you start

- A staging copy of the store, or a test site, with WooCommerce, the builder, and this plugin's release zip active.
- `WP_DEBUG` and `WP_DEBUG_LOG` on, so problems show up in `wp-content/debug.log`.
- A GLB model (any small one, for example `tests/fixtures/models/BoxTextured.glb` from this repo) and two product images.
- A browser with its DevTools open: keep the Console tab and the Network tab in view.

## Steps

Run steps 1 to 7 for each builder. Record each step as pass, fail (with what you saw) or not run (and why).

### 1. A product with a model (SPEC §6 F1, §7 Product models)

- **Do:** Create a simple product with two images (the main image and one gallery image). In its "3D models" panel, add the GLB with a poster image and place it after the first image. Update the product.
- **Expect:** The product saves. When you reopen it, the panel shows the model in that position.

### 2. Gallery in the builder's product template (SPEC §6 F2, §7 Gallery, §5 Must never 2)

- **Do:** Open the product with the builder's own single-product template, which shows WooCommerce's product images element: Oxygen's "Product Images", or Elementor Pro's "Product Images" widget.
- **Expect:** The model slide appears between the two images. Its thumbnail shows the poster. Both store images are still there, in their order. Pressing "View in 3D" loads the model.
- **If the builder replaces WooCommerce's gallery markup** and there is no model slide, record **"gallery not supported"** rather than fail, and check the shortcode instead: add the builder's shortcode element (Oxygen "Shortcode", Elementor "Shortcode" widget) to the single-product template with `[performant_3d_viewer]` and no `id`, then view the product logged out.
- **Expect (shortcode in the template):** the product's models show one under another, in the order of its "3D models" box, each with its own poster and a "View in 3D" button that loads that model. A product without models shows nothing from the shortcode, and its page source has no `/performant-3d-viewer/`.
- **Use one or the other.** If the template has both the builder's gallery element with model slides and this shortcode, each model shows twice; that is the template's choice, not a failure.

### 3. Shortcode (SPEC §6 F5, §7 Shortcode and Viewer, §8)

- **Do:** On a page built with the builder, add the builder's shortcode element (Oxygen "Shortcode", Elementor "Shortcode" widget) with `[performant_3d_viewer id=<model ID> poster=<image ID> alt="<description>"]`. You'll find the IDs in the media library's attachment URLs. View the page logged out.
- **Expect:** The poster and a "View in 3D" button show. Until you press it, the Network tab has no `model-viewer.min.js` and no `.glb`. When you press it, the model loads in place. Dragging rotates it, and the mouse wheel (or a pinch) zooms. The Console has no errors from URLs containing `/performant-3d-viewer/`.

### 3b. Elementor widget (SPEC §12 F12; Elementor only)

- **Do:** In Elementor's editor, add the "Performant 3D Viewer" widget (General) to a page. Without a model it says "Choose a 3D model". Choose the GLB, a poster and alt text, update, and view the page logged out. Then put the widget with no model in a single-product template (Pro) and view a product with models, and one without.
- **Also:** Confirm the widget is listed under General on the Elementor version installed, and note that version in your results row.
- **Also:** In the Style tab's "Look" section, set a background colour (a solid one) and update the page. On a product whose "3D models" box turned the screenshot button off, the widget keeps it off even with "Show the screenshot button" on: only the widget's switch off overrides the box.
- **Expect:** The editor shows the poster only, with no console errors. The page shows the viewer as in step 3, with the background colour you set behind the model. On the product, the product's models show, and nothing shows for a product without models. A page without the widget has no `/performant-3d-viewer/` in its source.

### 4. Full screen (SPEC §6 F3; run once #15 is merged)

- **Do:** On the page from step 3 and on the product from step 2, load the model, then enter and leave full screen. Repeat on a phone, using iPhone Safari if you have one.
- **Expect:** Full screen opens and closes, and the page is back where it was. On a phone the overlay covers the whole screen, and the page behind it doesn't scroll.

### 5. Failure (SPEC §5 Must never 5)

- **Do:** Upload a second GLB and put it in a second shortcode on the builder page, with the same poster. Then rename that file in `wp-content/uploads/…` (for example, add `.renamed`) so its URL returns 404. View the page and press "View in 3D".
- **Expect:** The poster stays, "3D view unavailable" shows on it, and the rest of the page still shows and works (text, links, the builder's other elements).

### 6. Nothing on other pages (SPEC §5 Must never 1, §8)

- **Do:** Open a page built with the builder that has no model, logged out, and view its source (Ctrl+U or Cmd+Option+U).
- **Expect:** Search the source for `/performant-3d-viewer/`: there are no matches.

### 7. The builder's editor (SPEC §9)

- **Do:** Open the product template from step 2 and the page from step 3 in the builder's editor. Change some text and save.
- **Expect:** The editor opens without an error message and without Console errors from `/performant-3d-viewer/`. The save succeeds, and `wp-content/debug.log` has nothing from our plugin's files.

## When you're done

- Add your row to the results table in a PR, or paste it into the release PR's checklist comment.
- Check `wp-content/debug.log` for lines that mention `performant-3d-viewer`. If there are any, they fail the step that produced them.
