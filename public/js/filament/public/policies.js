(function () {
    'use strict';

    var links = Array.prototype.slice.call(
        document.querySelectorAll('.tl-policy-toc a[href^="#"], .tl-policy-mobile-toc a[href^="#"]'),
    );

    if (links.length === 0) return;

    var linksById = links.reduce(function (map, link) {
        var id = link.getAttribute('href').slice(1);
        map[id] = map[id] || [];
        map[id].push(link);
        return map;
    }, {});

    var sections = Object.keys(linksById)
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);

    function setCurrent(id) {
        links.forEach(function (link) {
            if (link.getAttribute('href') === '#' + id) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    links.forEach(function (link) {
        link.addEventListener('click', function () {
            setCurrent(link.getAttribute('href').slice(1));
        });
    });

    if (!('IntersectionObserver' in window)) {
        setCurrent(window.location.hash.slice(1) || 'information-we-collect');
        return;
    }

    var visible = new Map();
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                visible.set(entry.target.id, entry.boundingClientRect.top);
            } else {
                visible.delete(entry.target.id);
            }
        });

        if (visible.size === 0) return;

        var current = Array.from(visible.entries()).sort(function (a, b) {
            return Math.abs(a[1]) - Math.abs(b[1]);
        })[0];

        setCurrent(current[0]);
    }, {
        rootMargin: '-14% 0px -72% 0px',
        threshold: 0,
    });

    sections.forEach(function (section) { observer.observe(section); });
    setCurrent(window.location.hash.slice(1) || 'information-we-collect');
})();
