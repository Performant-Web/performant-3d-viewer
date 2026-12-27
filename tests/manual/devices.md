# Phones: the release checklist for a real iPhone and Android phone

Before each release, a person runs these steps on a real phone, because the emulators in our tests don't show what iOS Safari and a mid-range Android phone do (SPEC §3 P3 and P4; SPEC §8; factory QUALITY §7). The checklist takes about 30 minutes. Builders are checked in [`builders.md`](builders.md).

Use one iPhone on a current iOS in Safari, and one mid-range Android phone in Chrome. Record the exact models in the Results table.

## Results

Add a row for each run, newest first. Post the filled-in steps as a checklist comment on the release PR, and open an issue for each failed step.

| Date | Plugin version | Device and OS | Browser | Network | Model and size | Result | Run by |
|---|---|---|---|---|---|---|---|

## Before you start

- A staging copy of the store with WooCommerce and this plugin's release zip active, on a public HTTPS address the phones can reach.
- A product with two images and one GLB between 5 and 10 MB, with a poster image, placed after the first image in its "3D models" box. Record the model's name and size.
- `tests/fixtures/models/BoxTextured.glb` from this repo, attached to a second product or page, for the colour step.
- A way to see the network and console on the phone where you can: Safari's Web Inspector from a Mac, or Chrome's remote debugging from a computer. Where you have neither, say so in the row and use the desktop's network panel for that step.

## Steps

Run steps 1 to 9 on each phone. Record each step as pass, fail (with what you saw) or not run (and why).

### 1. Product page before the tap (SPEC §6 F2, §5 Must never 1 and 2)

- **Do:** Open the product on the phone, logged out, and scroll the gallery.
- **Expect:** The model slide sits after the first image and shows its poster. The store's images are still there, in their order. In the network panel, nothing from `/performant-3d-viewer/` loads before you tap "View in 3D" (no `model-viewer` script and no `.glb`).

### 2. Load on 4G (SPEC §8)

- **Do:** On the phone's own mobile data, with Wi-Fi off, tap "View in 3D" and time how long the model takes to become interactive. If the phone has no mobile data, use the desktop's network panel with its "Fast 4G" preset and say so in the row.
- **Expect:** The 5–10 MB model is interactive within about 3 seconds. Write the time in the row.

### 3. One-finger orbit and page scroll (SPEC §6 F3)

- **Do:** Drag one finger across the model to rotate it. Then swipe up and down on the page outside the model.
- **Expect:** The model rotates. The vertical swipe outside the model scrolls the page.

### 4. Pinch zoom (SPEC §3 P4, §8)

- **Do:** Pinch the model in and out 20 times.
- **Expect:** No crash, and no page reload. The model zooms each time.

### 5. Full screen and rotation (SPEC §6 F3, §3 P4)

- **Do:** Note the page's scroll position. Press "Full screen", then rotate the phone to landscape and back to portrait. Then press "Exit full screen".
- **Expect:** On iPhone, the model fills the whole screen as an overlay, and the page behind it doesn't scroll. On Android, the browser's full screen (the Fullscreen API) shows the model. After "Exit full screen", the page is back where it was, at the same scroll position.

### 6. Reset view (SPEC §6 F3)

- **Do:** Rotate and zoom the model, then press "Reset view".
- **Expect:** The camera returns to its starting view.

### 7. Switch images and models in full screen (SPEC §6 F3)

- **Do:** Press "Full screen" on the product, then move between the store's images and the model.
- **Expect:** Each slide shows in the same full-screen viewer. Nothing is left behind when you move to the next slide.

### 8. Colour (SPEC §3 P3, §6 F4)

- **Do:** On a page with `BoxTextured.glb`, tap "View in 3D" and compare the model with `tests/e2e/visual.spec.ts-snapshots/BoxTextured-chrome-linux.png` from this repo.
- **Expect:** The model looks like the snapshot: the texture shows, and the model isn't white or washed out.

### 9. Failure (SPEC §5 Must never 5)

- **Do:** Load the product page on the phone, then turn on airplane mode. Tap "View in 3D".
- **Expect:** The poster stays, and "3D view unavailable" shows. The rest of the page still works. Turn airplane mode off afterwards.

### 10. Screenshot (SPEC §12 F11)

- **Do:** Press "Screenshot" on a started viewer.
- **Expect:** The PNG saves or opens, or the error line shows; the page keeps working. (Answers the SPEC's iPhone Safari open question.)

## When you're done

- Add your row to the results table in a PR, or paste it into the release PR's checklist comment, with the time from step 2.
- Check the phone's browser console for errors from `/performant-3d-viewer/`. If there are any, they fail the step that produced them.
