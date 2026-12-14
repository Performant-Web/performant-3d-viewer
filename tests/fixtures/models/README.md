# Test models

- `Box.glb`: "Box" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/Box), © 2017 Cesium, licensed [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
- `Box-draco.glb`: the same model, Draco-compressed with `npx @gltf-transform/cli draco Box.glb Box-draco.glb` (same licence and credit).
- `BoxTextured.glb`: "Box Textured" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/BoxTextured), © 2017 Cesium, licensed [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The asset's metadata also lists a Cesium trademark (`LicenseRef-LegalMark-Cesium`) that the licence doesn't cover.
- `BoxTextured-ktx2.glb`: the same model with its texture in KTX2 (Basis Universal ETC1S, `KHR_texture_basisu`), made with `npx @gltf-transform/cli etc1s BoxTextured.glb BoxTextured-ktx2.glb` (glTF-Transform 4.5.1, KTX-Software 4.4.2's `ktx` on the PATH; same licence and credit).
- `MetalRoughSpheresNoTextures.glb`: "Metal-Rough Spheres (textureless)" from the Khronos Group [glTF-Sample-Assets](https://github.com/KhronosGroup/glTF-Sample-Assets/tree/main/Models/MetalRoughSpheresNoTextures), by Krill Gavrilov, 2019, [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/).
- `ChamferCube.stl`: a 20 mm cube with its four vertical edges chamfered (28 triangles, binary STL), made for this plugin's tests and dedicated to the public domain ([CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/)). The STL fixture for #26: the viewer shows the GLB `StlAttachments` makes from it.

`BoxTextured.glb`, `BoxTextured-ktx2.glb`, `MetalRoughSpheresNoTextures.glb` and `ChamferCube.stl` are the visual-regression fixtures (`tests/e2e/visual.spec.ts`, #17).
