(function () {
    'use strict';

    var config = window.__theralinkHome;

    if (!config || !config.urls) {
        return;
    }

    var hero = document.getElementById('tl-hero');
    var canvas = document.getElementById('tl-canvas');

    if (!hero || !canvas) {
        return;
    }

    var reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    var injectionStarted = false;
    var idleHandle = null;
    var paintRaf = null;

    function hasWebGL() {
        try {
            var testCanvas = document.createElement('canvas');

            if (!window.WebGLRenderingContext) {
                return false;
            }

            var context = testCanvas.getContext('webgl') || testCanvas.getContext('experimental-webgl');

            if (!context) {
                return false;
            }

            var loseContext = context.getExtension('WEBGL_lose_context');

            if (loseContext) {
                loseContext.loseContext();
            }

            return true;
        } catch (error) {
            return false;
        }
    }

    function shouldStayStatic() {
        var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        var saveData = !!(connection && connection.saveData);

        if (reducedMotionQuery.matches) {
            return 'reduced-motion';
        }

        if (saveData) {
            return 'save-data';
        }

        if (!hasWebGL()) {
            return 'webgl-unavailable';
        }

        return null;
    }

    function applyStaticPosterMode(reason) {
        document.body.classList.add('tl-static');
        hero.style.removeProperty('--tl-cinematic-track-height');
        hero.dataset.scene = 'static';
        hero.dataset.phase = 'enter';
        hero.dataset.qualityTier = 'static';
        hero.dataset.staticReason = reason || 'unavailable';
        hero.dataset.rendering = 'false';
        canvas.dataset.qualityTier = 'static';
        canvas.dataset.postProcessing = 'disabled';
        canvas.dataset.shadows = 'disabled';
    }

    function loadClassicScript(src) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = src;
            script.onload = function () {
                resolve();
            };
            script.onerror = function () {
                reject(new Error('script load failed: ' + src));
            };
            document.body.appendChild(script);
        });
    }

    function injectImportMap(threeShimUrl, nonce) {
        var script = document.createElement('script');
        script.type = 'importmap';

        if (nonce) {
            script.nonce = nonce;
        }

        script.textContent = JSON.stringify({
            imports: {
                three: threeShimUrl
            }
        });
        document.body.appendChild(script);

        return Promise.resolve();
    }

    function loadModuleScript(src, nonce) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.type = 'module';
            script.src = src;

            if (nonce) {
                script.nonce = nonce;
            }

            script.onload = function () {
                resolve();
            };
            script.onerror = function () {
                reject(new Error('module load failed: ' + src));
            };
            document.body.appendChild(script);
        });
    }

    function runSequentialChain(urls, nonce) {
        return loadClassicScript(urls.three)
            .then(function () {
                return injectImportMap(urls.threeShim, nonce);
            })
            .then(function () {
                return loadClassicScript(urls.gsap);
            })
            .then(function () {
                return loadClassicScript(urls.scrollTrigger);
            })
            .then(function () {
                return loadClassicScript(urls.config);
            })
            .then(function () {
                return loadClassicScript(urls.scene);
            })
            .then(function () {
                return loadClassicScript(urls.workspace);
            })
            .then(function () {
                return loadModuleScript(urls.post, nonce);
            })
            .then(function () {
                return loadClassicScript(urls.reveal);
            });
    }

    function showHandoffLoader() {
        if (window.TheraLinkHomeLoader && typeof window.TheraLinkHomeLoader.showHandoff === 'function') {
            window.TheraLinkHomeLoader.showHandoff();
        }
    }

    function startInjection() {
        if (injectionStarted) {
            return;
        }

        injectionStarted = true;

        var staticReason = shouldStayStatic();

        if (staticReason) {
            applyStaticPosterMode(staticReason);
            return;
        }

        showHandoffLoader();

        runSequentialChain(config.urls, config.nonce || '')
            .catch(function () {
                applyStaticPosterMode('script-load-failure');

                if (window.TheraLinkHomeLoader && typeof window.TheraLinkHomeLoader.dismiss === 'function') {
                    window.TheraLinkHomeLoader.dismiss();
                }
            });
    }

    function scheduleInjection() {
        paintRaf = window.requestAnimationFrame(function () {
            paintRaf = null;

            paintRaf = window.requestAnimationFrame(function () {
                paintRaf = null;

                if (typeof window.requestIdleCallback === 'function') {
                    idleHandle = window.requestIdleCallback(startInjection, { timeout: 1500 });
                } else {
                    window.setTimeout(startInjection, 60);
                }
            });
        });
    }

    var staticReason = shouldStayStatic();

    if (staticReason) {
        applyStaticPosterMode(staticReason);
        return;
    }

    scheduleInjection();
}());
