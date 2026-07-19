// Desktop-only post-processing loader (ES module, deferred).
//
// Tablet, mobile, reduced-motion, and Save Data sessions never fetch the composer modules.
// Desktop imports remain asynchronous and do not block the headline, navigation, or fallback.

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
const saveData = !!(connection && connection.saveData);
const eligible = window.innerWidth >= 1120 && !reducedMotion && !saveData;
let loadPromise = null;

window.TheraLinkLoadPostProcessing = function loadPostProcessing() {
    if (reducedMotion || saveData) return Promise.resolve(null);
    if (window.TheraLinkPost) return Promise.resolve(window.TheraLinkPost);
    if (loadPromise) return loadPromise;

    loadPromise = Promise.all([
        import('/js/vendor/three/0.158.0/jsm/postprocessing/EffectComposer.js'),
        import('/js/vendor/three/0.158.0/jsm/postprocessing/RenderPass.js'),
        import('/js/vendor/three/0.158.0/jsm/postprocessing/ShaderPass.js'),
        import('/js/vendor/three/0.158.0/jsm/postprocessing/OutputPass.js'),
        import('/js/vendor/three/0.158.0/jsm/postprocessing/UnrealBloomPass.js'),
        import('/js/vendor/three/0.158.0/jsm/postprocessing/SAOPass.js')
    ]).then(function (modules) {
        window.TheraLinkPost = {
            EffectComposer: modules[0].EffectComposer,
            RenderPass: modules[1].RenderPass,
            ShaderPass: modules[2].ShaderPass,
            OutputPass: modules[3].OutputPass,
            UnrealBloomPass: modules[4].UnrealBloomPass,
            SAOPass: modules[5].SAOPass
        };

        window.dispatchEvent(new Event('theralink:webgl-ready'));
        return window.TheraLinkPost;
    }).catch(function (error) {
        loadPromise = null;
        if (window.console && window.console.warn) {
            window.console.warn('[TheraLink] post-processing modules unavailable; using direct render.', error);
        }
        return null;
    });

    return loadPromise;
};

if (eligible) {
    window.TheraLinkLoadPostProcessing();
}
