# Roadmap

**Now: v0.1** (the free scope in SPEC §6). The planner fills this repo's queue with `ready` issues from SPEC.md (factory#319); the developer workflow takes the highest-priority, then oldest, pickable one every 30 minutes (factory DECISIONS rows 90 and 94).

**Then: v0.2** (SPEC §12: F7 OBJ, F8 appearance, F9 environment image, F10 size, F11 screenshot, F12 Elementor widget). v0.2 issues do not wait for a release (Mike, 2026-12-25, issue #199).

Build order for v0.2, after the v0.1 milestones:
1. F7 OBJ: `Formats` (`.obj`, `.mtl`), then `ObjReader` and `MtlReader`, `ObjToGlb`, `ObjAttachments`, the "3D models" box row and the `Uninstaller` rule.
2. F8 appearance: `Appearance` and the new keys in `ProductModels`, then the box fields, then the shortcode and block overrides.
3. F9 environment image and F10 size: both on `Appearance` and the box, after F8.
4. F11 screenshot: `assets/js/screenshot.js` and the box setting, after F8 (it shares the box's saving).
5. F12 Elementor widget: last; it reuses the shortcode's controls from F8 to F11.

**Next:** feedback from the first users, then the Pro candidates in SPEC §6 (in the Pro repo, once v0.1 ships), and Mike's decisions on AR, the download button and site-wide defaults (SPEC §12, Not in v0.2).
