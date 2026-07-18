// Phase 4 post-processing loader (ES module, deferred).
//
// Pulls the vendored r158 EffectComposer passes (which import the shared UMD three via the
// import-map "three" shim), publishes them on window.TheraLinkPost, and signals the scene.
// It runs after first paint, so the hero starts on renderer.render and upgrades to the
// composer once these arrive — the composer never blocks the LCP headline.

import { EffectComposer } from '/js/vendor/three/0.158.0/jsm/postprocessing/EffectComposer.js';
import { RenderPass } from '/js/vendor/three/0.158.0/jsm/postprocessing/RenderPass.js';
import { ShaderPass } from '/js/vendor/three/0.158.0/jsm/postprocessing/ShaderPass.js';
import { OutputPass } from '/js/vendor/three/0.158.0/jsm/postprocessing/OutputPass.js';
import { UnrealBloomPass } from '/js/vendor/three/0.158.0/jsm/postprocessing/UnrealBloomPass.js';
import { SAOPass } from '/js/vendor/three/0.158.0/jsm/postprocessing/SAOPass.js';

window.TheraLinkPost = {
    EffectComposer: EffectComposer,
    RenderPass: RenderPass,
    ShaderPass: ShaderPass,
    OutputPass: OutputPass,
    UnrealBloomPass: UnrealBloomPass,
    SAOPass: SAOPass
};

window.dispatchEvent(new Event('theralink:webgl-ready'));
