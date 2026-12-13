# Test models

- `Box.glb`: "Box" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/Box), © 2017 Cesium, licensed [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
- `Box-draco.glb`: the same model, Draco-compressed with `npx @gltf-transform/cli draco Box.glb Box-draco.glb` (same licence and credit).
- `BoxTextured.glb`: "Box Textured" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/BoxTextured), © 2017 Cesium, licensed [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The asset's metadata also lists a Cesium trademark (`LicenseRef-LegalMark-Cesium`) that the licence doesn't cover.
- `MetalRoughSpheresNoTextures.glb`: "Metal-Rough Spheres (textureless)" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/MetalRoughSpheresNoTextures), by Krill Gavrilov, 2019, [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/).

`BoxTextured.glb` and `MetalRoughSpheresNoTextures.glb` are the visual-regression fixtures (`tests/e2e/visual.spec.ts`, #17).
