(function () {
    'use strict';

    /* V-MOTION: below-hero scroll reveals via the vendored GSAP already on the
       page. No scene coupling — bails silently when the vendor globals or the
       reveal targets are missing. Hidden initial state exists only under
       html.tl-motion (added below), so no-JS never hides content. */

    if (!window.gsap || !window.ScrollTrigger) {
        return;
    }

    if (!document.querySelector('.tl-content-theme .tl-reveal')) {
        return;
    }

    window.gsap.registerPlugin(window.ScrollTrigger);

    var mm = window.gsap.matchMedia();

    mm.add('(prefers-reduced-motion: no-preference)', function () {
        document.documentElement.classList.add('tl-motion');

        var singles = window.gsap.utils.toArray('.tl-content-theme .tl-reveal');

        singles.forEach(function (el) {
            window.gsap.to(el, {
                opacity: 1,
                y: 0,
                duration: 0.7,
                ease: 'power2.out',
                scrollTrigger: {
                    trigger: el,
                    start: 'top 82%',
                    once: true,
                },
            });
        });

        return function () {
            document.documentElement.classList.remove('tl-motion');
        };
    });
})();
