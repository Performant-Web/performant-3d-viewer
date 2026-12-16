# Performant 3D Viewer for WooCommerce

> **In development.** Not released yet; nothing here is ready to install. Follow progress in the issues.

3D model viewer for WordPress and WooCommerce: show GLB/glTF models with textures in product galleries, lightboxes and pages, fast on mobile.

- What it will do: [SPEC.md](SPEC.md)
- What's next: [ROADMAP.md](ROADMAP.md)
- Working in this repo (people and agents): [AGENTS.md](AGENTS.md)
- Testing before a release: the [builders checklist](tests/manual/builders.md) (Oxygen and Elementor, run by a person)
- Plugin page: [performantweb.com/plugins/3d-viewer](https://performantweb.com/plugins/3d-viewer)

Free and GPL. Part of the [Performant](https://performantweb.com) plugin collection.

## WordPress.org review notes

A check of everything bundled under `assets/vendor/` against the wordpress.org [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), so it can be confirmed before submission (#45, SPEC §11 decision 3). Checked 2026-12-15 against model-viewer 4.4.0 and three 0.183.2. Redo it whenever `assets/vendor/model-viewer/VERSION` changes. Findings are fixed in their own issues, not here.

What is bundled (`assets/vendor/model-viewer/`):

| File | What it is | Licence |
| --- | --- | --- |
| `model-viewer.min.js` | `@google/model-viewer` 4.4.0, `dist/model-viewer.min.js`. One file that also contains three.js, lit 3.3.3, fflate and `@monogrid/gainmap-js` | Apache-2.0 (model-viewer); MIT (three.js, fflate, gainmap-js); BSD-3-Clause (lit) |
| `LICENSE` | model-viewer's licence file: the Apache License 2.0 text | n/a |
| `decoders/draco/draco_decoder.wasm`, `draco_wasm_wrapper.js`, `README.md` | Draco glTF decoder, from three 0.183.2 `examples/jsm/libs/draco/gltf/` (README from `draco/`) | Apache-2.0 |
| `decoders/basis/basis_transcoder.js`, `.wasm`, `README.md` | Basis Universal transcoder, from three 0.183.2 `examples/jsm/libs/basis/` | Apache-2.0 |

The licences inside `model-viewer.min.js` come from its own `@license` headers: lit's `Copyright 2017 Google LLC, SPDX-License-Identifier: BSD-3-Clause`, three.js's `Copyright 2010-2026 Three.js Authors, SPDX-License-Identifier: MIT`, fflate's `Licensed under MIT`, and 46 headers pointing to `http://www.apache.org/licenses/LICENSE-2.0` for model-viewer itself. gainmap-js has no header in the bundle; its npm package says MIT. The decoders' licences are in their `README.md` files ("[Apache License 2.0](https://github.com/google/draco/blob/master/LICENSE)", "[Apache License 2.0](https://github.com/BinomialLLC/basis_universal/blob/master/LICENSE)").

### 1. Licence compatibility: pass, with a finding

[Guideline 1](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#1-plugins-must-be-compatible-with-the-gnu-general-public-license): "Although any GPL-compatible license is acceptable, using the same license as WordPress — “GPLv2 or later” — is strongly recommended. All code, data, and images — anything stored in the plugin directory hosted on WordPress.org — must comply with the GPL or a GPL-Compatible license. Included third-party libraries, code, images, or otherwise, must be compatible. For a specific list of compatible licenses, please read the [GPL-Compatible license list](https://www.gnu.org/philosophy/license-list.html#GPLCompatibleLicenses) on gnu.org."

The GNU list ([license-list.html](https://www.gnu.org/licenses/license-list.html)) puts every licence here under "GPL-Compatible Free Software Licenses". gnu.org could not be reached when this was written (2026-12-15), so these three quotes were not re-read from the page that day: confirm them at the links before submission.

- [Apache License, Version 2.0](https://www.gnu.org/licenses/license-list.html#apache2): "This is a free software license, compatible with version 3 of the GNU GPL. Please note that this license is not compatible with GPL version 2, because it has some requirements that are not in that GPL version."
- [Expat License](https://www.gnu.org/licenses/license-list.html#Expat) (the MIT licence of three.js, fflate and gainmap-js): "This is a lax, permissive non-copyleft free software license, compatible with the GNU GPL. It is sometimes ambiguously referred to as the MIT License."
- [Modified BSD license](https://www.gnu.org/licenses/license-list.html#ModifiedBSD) (lit's BSD-3-Clause): "This is the original BSD license, modified by removal of the advertising clause. It is a lax, permissive non-copyleft free software license, compatible with the GNU GPL."

The plugin is "GPLv2 or later" (`performant-3d-viewer.php`: `License: GPL-2.0-or-later`; `readme.txt`: `License: GPLv2 or later`). Apache-2.0 is not compatible with GPLv2 alone but is with GPLv3, so the plugin as distributed, with model-viewer in it, can be used under GPLv3, which "or later" allows. That is the arrangement Mike decided on #45 (12-14); the sources agree with it, so the header stays.

Apache-2.0 section 4(a) asks that recipients get a copy of the licence: `assets/vendor/model-viewer/LICENSE` is that text, and it covers the Draco and Basis files too. Neither npm package has a `NOTICE` file, so section 4(d) asks for nothing.

**Finding:** the MIT and BSD-3-Clause licences ask that their copyright and permission notice go with every copy. The bundle has the copyright lines and SPDX tags, but not the licence texts of three.js, fflate, gainmap-js or lit, and `readme.txt` names three.js but not lit, fflate or gainmap-js.

### 2. Human-readable code: pass

[Guideline 4](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#4-code-must-be-mostly-human-readable): "We require developers to provide public, maintained access to their source code and any build tools in one of the following ways: Include the source code in the deployed plugin; A link in the readme to the development location."

`model-viewer.min.js` is the library's own published minified build, not something we minified or obfuscated. `readme.txt`, "Third-party libraries", links the source of each with its version: `model-viewer 4.4.0 by Google, Apache-2.0, https://github.com/google/model-viewer (includes three.js, MIT, https://github.com/mrdoob/three.js)`, and the Draco and Basis lines with `from three.js 0.183.2`. The decoders' `.wasm` files are compiled from those linked repositories; their `.js` wrappers are Emscripten output, shipped as three.js publishes them.

### 3. No remote loading of code: pass, with a finding

[Guideline 8](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#8-plugins-may-not-send-executable-code-via-third-party-systems): "Executing outside code within a plugin when not acting as a service is not allowed, for example: […] Calling third party CDNs for reasons other than font inclusions; all non-service related JavaScript and CSS must be included locally".

The library names three outside URLs as defaults, each used only when the page sets no location of its own:

- `dracoDecoderLocation || "https://www.gstatic.com/draco/versioned/decoders/1.5.6/"`: `assets/js/loader.js` sets `window.ModelViewerElement.dracoDecoderLocation = vendor + 'decoders/draco/'` before the library loads.
- `ktx2TranscoderLocation || "https://www.gstatic.com/basis-universal/versioned/2021-04-15-ba1c3e4/"`: `loader.js` sets `ktx2TranscoderLocation = vendor + 'decoders/basis/'`.
- `lottieLoaderLocation || "https://cdn.jsdelivr.net/npm/three@0.149.0/examples/jsm/loaders/LottieLoader.js"`: not set by `loader.js`. It is fetched only if something calls the element's `createLottieTexture()`, which nothing in this plugin does.

`vendor` is built from `loader.js`'s own `src`, so both decoder locations are this plugin's folder (SPEC §5.4). `meshoptDecoderLocation` has no default and is not set, so it loads nothing. `tests/e2e/org/no-outbound.spec.ts` checks that opening a viewer makes no outside request.

**Finding:** the Lottie fallback is a third-party CDN URL in shipped code. It can't be reached through this plugin, but a reviewer's scan will find the string, and a theme or another plugin calling `createLottieTexture()` on our viewer would load code from jsDelivr.

### 4. The vendored files are the published versions: pass

Every file was compared with the npm tarballs of the versions in `VERSION` (`@google/model-viewer` 4.4.0, `three` 0.183.2), after checking each tarball against the registry's `dist.shasum` and `dist.integrity`. All match byte for byte except `model-viewer.min.js`, which is the published file without its last line, `//# sourceMappingURL=model-viewer.min.js.map` (the map isn't shipped). With that line removed the published file's SHA-256 is ours: `9fc5a8ed24d532515cb25004ed819d1f2f52145ba07d1381ca224484ed0c46c4`. The commands and output are in the pull request for #45; to redo it:

```bash
curl -sO https://registry.npmjs.org/@google/model-viewer/-/model-viewer-4.4.0.tgz
curl -sO https://registry.npmjs.org/three/-/three-0.183.2.tgz
sha1sum *.tgz   # compare with: npm view <package>@<version> dist.shasum
mkdir mv three && tar -xzf model-viewer-4.4.0.tgz -C mv && tar -xzf three-0.183.2.tgz -C three
head -c -45 mv/package/dist/model-viewer.min.js | sha256sum   # drops the sourceMappingURL line
sha256sum mv/package/LICENSE three/package/examples/jsm/libs/basis/* three/package/examples/jsm/libs/draco/gltf/draco_* three/package/examples/jsm/libs/draco/README.md
sha256sum $(find assets/vendor -type f)   # in this repo; compare with the lines above
```
