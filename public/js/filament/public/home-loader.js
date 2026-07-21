(function () {
    'use strict';

    const hero = document.getElementById('tl-hero');
    const loader = document.querySelector('[data-home-loader]');

    if (!hero || !loader) return;

    let dismissed = false;
    let cleanupTimer = null;

    function removeLoader() {
        window.clearTimeout(cleanupTimer);
        loader.removeEventListener('transitionend', handleTransitionEnd);
        loader.remove();
    }

    function handleTransitionEnd(event) {
        if (event.target !== loader || event.propertyName !== 'opacity') return;
        removeLoader();
    }

    function dismissLoader() {
        if (dismissed) return;
        dismissed = true;
        window.clearTimeout(failsafeTimer);
        observer.disconnect();
        loader.addEventListener('transitionend', handleTransitionEnd);
        loader.classList.add('is-dismissing');
        cleanupTimer = window.setTimeout(removeLoader, 500);
    }

    function sceneHasLanded() {
        return hero.dataset.scene === 'ready' || hero.dataset.scene === 'static';
    }

    const observer = new MutationObserver(function (mutations) {
        const sceneChanged = mutations.some(function (mutation) {
            return mutation.type === 'attributes' && mutation.attributeName === 'data-scene';
        });

        if (sceneChanged && sceneHasLanded()) dismissLoader();
    });

    // Failsafe: if the scene scripts never run (failed load, blocked), data-scene
    // never leaves "loading" and no mutation arrives — force-dismiss the same way.
    const failsafeTimer = window.setTimeout(dismissLoader, 8000);

    if (sceneHasLanded()) {
        dismissLoader();
        return;
    }

    observer.observe(hero, { attributes: true, attributeFilter: ['data-scene'] });
}());
