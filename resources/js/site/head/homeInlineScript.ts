/**
 * Home's inline head script, verbatim from production (home.blade.php): it sets `js-ready` before first paint,
 * so the CSS can start the hero and reveal states, and reveals anything the observer has not after 2 s.
 */
export const HOME_INLINE_SCRIPT = String.raw`
    (function(){
        document.documentElement.classList.add('js-ready');
        var hero = document.querySelector('.tl-ph-hero');
        if (hero) {
            hero.classList.add('hero-loading');
        }
        setTimeout(function(){
            if (hero && !hero.classList.contains('hero-ready')) {
                hero.classList.remove('hero-loading');
                hero.classList.add('hero-ready');
                hero.classList.add('hero-chain-walking');
                var path = hero.querySelector('.tl-ph-hero__thread-path');
                if (path) {
                    path.style.opacity = '1';
                    path.style.strokeDasharray = 'none';
                    path.style.strokeDashoffset = '0';
                }
            }
            // Fallback: reveal any data-reveal elements not yet revealed by the observer
            var els = document.querySelectorAll('[data-reveal]:not(.is-revealed)');
            for (var i = 0; i < els.length; i++) { els[i].classList.add('is-revealed'); }
        }, 2000);
    })();
    `;
