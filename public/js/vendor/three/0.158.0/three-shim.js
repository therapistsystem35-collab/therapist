// TheraLink import-map shim.
//
// The landing hero runs on the legacy UMD `three.min.js` (global `window.THREE`, r158),
// because `home-workspace.js` boots synchronously at parse time and requires a global THREE.
// The Phase 4 post-processing addons (EffectComposer, SAOPass, UnrealBloomPass, …) are ESM-only
// in r158 and `import … from 'three'`. This shim re-exports the single UMD instance so the
// addons share it — one copy of three on the wire, no dual-instance duck-typing surprises.
//
// The import map maps the bare specifier "three" to this file. It is evaluated after parse
// (deferred module graph), by which point the classic UMD script has already set window.THREE.

const T = window.THREE;

if (!T) {
    throw new Error('[TheraLink] three global (window.THREE) missing before post-processing shim ran.');
}

export default T;

export const ACESFilmicToneMapping = T.ACESFilmicToneMapping;
export const AddEquation = T.AddEquation;
export const AdditiveBlending = T.AdditiveBlending;
export const BufferGeometry = T.BufferGeometry;
export const CineonToneMapping = T.CineonToneMapping;
export const Clock = T.Clock;
export const Color = T.Color;
export const ColorManagement = T.ColorManagement;
export const CustomBlending = T.CustomBlending;
export const DepthStencilFormat = T.DepthStencilFormat;
export const DepthTexture = T.DepthTexture;
export const DstAlphaFactor = T.DstAlphaFactor;
export const DstColorFactor = T.DstColorFactor;
export const Float32BufferAttribute = T.Float32BufferAttribute;
export const HalfFloatType = T.HalfFloatType;
export const LinearToneMapping = T.LinearToneMapping;
export const Matrix4 = T.Matrix4;
export const Mesh = T.Mesh;
export const MeshBasicMaterial = T.MeshBasicMaterial;
export const MeshNormalMaterial = T.MeshNormalMaterial;
export const NearestFilter = T.NearestFilter;
export const NoBlending = T.NoBlending;
export const OrthographicCamera = T.OrthographicCamera;
export const RawShaderMaterial = T.RawShaderMaterial;
export const ReinhardToneMapping = T.ReinhardToneMapping;
export const SRGBTransfer = T.SRGBTransfer;
export const ShaderMaterial = T.ShaderMaterial;
export const UniformsUtils = T.UniformsUtils;
export const UnsignedInt248Type = T.UnsignedInt248Type;
export const Vector2 = T.Vector2;
export const Vector3 = T.Vector3;
export const WebGLRenderTarget = T.WebGLRenderTarget;
export const ZeroFactor = T.ZeroFactor;
