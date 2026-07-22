(function () {
    'use strict';

    var hero = document.getElementById('tl-hero');
    var loader = document.querySelector('[data-home-loader]');

    if (!hero || !loader) {
        return;
    }

    var dismissed = false;
    var handoffActive = false;
    var cleanupTimer = null;
    var handoffFailsafeTimer = null;
    var observer = null;

    function removeLoader() {
        window.clearTimeout(cleanupTimer);
        window.clearTimeout(handoffFailsafeTimer);
        loader.removeEventListener('transitionend', handleTransitionEnd);
        loader.remove();
    }

    function handleTransitionEnd(event) {
        if (event.target !== loader || event.propertyName !== 'opacity') {
            return;
        }

        removeLoader();
    }

    function dismissLoader() {
        if (dismissed) {
            return;
        }

        dismissed = true;
        handoffActive = false;
        window.clearTimeout(handoffFailsafeTimer);

        if (observer) {
            observer.disconnect();
            observer = null;
        }

        if (!loader.isConnected) {
            return;
        }

        if (!loader.classList.contains('is-handoff')) {
            removeLoader();
            return;
        }

        loader.addEventListener('transitionend', handleTransitionEnd);
        loader.classList.remove('is-handoff');
        loader.classList.add('is-dismissing');
        cleanupTimer = window.setTimeout(removeLoader, 500);
    }

    function sceneHasLanded() {
        return hero.dataset.scene === 'ready' || hero.dataset.scene === 'static';
    }

    function startHandoffFailsafe() {
        window.clearTimeout(handoffFailsafeTimer);
        handoffFailsafeTimer = window.setTimeout(function () {
            if (hero.dataset.scene === 'loading') {
                dismissLoader();
            }
        }, 6000);
    }

    function showHandoff() {
        if (dismissed || handoffActive) {
            return;
        }

        handoffActive = true;
        loader.classList.add('is-handoff');
        startHandoffFailsafe();

        if (sceneHasLanded()) {
            dismissLoader();
        }
    }

    observer = new MutationObserver(function (mutations) {
        var sceneChanged = mutations.some(function (mutation) {
            return mutation.type === 'attributes' && mutation.attributeName === 'data-scene';
        });

        if (sceneChanged && sceneHasLanded()) {
            dismissLoader();
        }
    });

    observer.observe(hero, { attributes: true, attributeFilter: ['data-scene'] });

    if (sceneHasLanded()) {
        dismissLoader();
    }

    window.TheraLinkHomeLoader = {
        showHandoff: showHandoff,
        dismiss: dismissLoader
    };
}());
