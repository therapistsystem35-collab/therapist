/**
 * About hero connection map — builds octopus paths from live hub/node
 * positions and traces each arm once (works on desktop / tablet / mobile).
 */
(function () {
    'use strict';

    var DRAW_MS = 720;
    var STAGGER_MS = 90;
    var SVG_NS = 'http://www.w3.org/2000/svg';

    function round(value) {
        return Math.round(value * 10) / 10;
    }

    function relativeBox(el, root) {
        var er = el.getBoundingClientRect();
        var rr = root.getBoundingClientRect();

        return {
            left: er.left - rr.left,
            top: er.top - rr.top,
            width: er.width,
            height: er.height,
            cx: er.left - rr.left + er.width / 2,
            cy: er.top - rr.top + er.height / 2,
        };
    }

    function pointOnCircle(cx, cy, radius, towardX, towardY) {
        var dx = towardX - cx;
        var dy = towardY - cy;
        var len = Math.hypot(dx, dy) || 1;

        return {
            x: cx + (dx / len) * radius,
            y: cy + (dy / len) * radius,
        };
    }

    function pointOnRectToward(box, towardX, towardY) {
        var dx = towardX - box.cx;
        var dy = towardY - box.cy;

        if (dx === 0 && dy === 0) {
            return { x: box.cx, y: box.cy };
        }

        var hw = box.width / 2;
        var hh = box.height / 2;
        var scaleX = dx !== 0 ? hw / Math.abs(dx) : Number.POSITIVE_INFINITY;
        var scaleY = dy !== 0 ? hh / Math.abs(dy) : Number.POSITIVE_INFINITY;
        var scale = Math.min(scaleX, scaleY);

        return {
            x: box.cx + dx * scale,
            y: box.cy + dy * scale,
        };
    }

    function curvedPath(from, to, hub) {
        var dx = to.x - from.x;
        var dy = to.y - from.y;
        var midX = (from.x + to.x) / 2;
        var midY = (from.y + to.y) / 2;
        var nx = -dy * 0.14;
        var ny = dx * 0.14;
        var outX = midX - hub.cx;
        var outY = midY - hub.cy;

        if (nx * outX + ny * outY < 0) {
            nx = -nx;
            ny = -ny;
        }

        var c1x = from.x + dx * 0.33 + nx;
        var c1y = from.y + dy * 0.33 + ny;
        var c2x = from.x + dx * 0.66 + nx;
        var c2y = from.y + dy * 0.66 + ny;

        return 'M ' + round(from.x) + ' ' + round(from.y)
            + ' C ' + round(c1x) + ' ' + round(c1y)
            + ', ' + round(c2x) + ' ' + round(c2y)
            + ', ' + round(to.x) + ' ' + round(to.y);
    }

    function clearGroup(group) {
        while (group.firstChild) {
            group.removeChild(group.firstChild);
        }
    }

    function revealPath(path) {
        path.style.transition = 'none';
        path.style.strokeDasharray = '';
        path.style.strokeDashoffset = '0';
        path.classList.add('is-drawn');
    }

    function drawPath(path, durationMs, delayMs) {
        var length = 0;

        try {
            length = path.getTotalLength();
        } catch (error) {
            revealPath(path);
            return;
        }

        if (!(length > 0)) {
            revealPath(path);
            return;
        }

        path.classList.remove('is-drawn');
        path.style.transition = 'none';
        path.style.strokeDasharray = String(length);
        path.style.strokeDashoffset = String(length);
        path.getBoundingClientRect();

        window.setTimeout(function () {
            path.style.transition = 'stroke-dashoffset ' + (durationMs / 1000) + 's ease-out';
            path.style.strokeDashoffset = '0';

            window.setTimeout(function () {
                // Swap draw-mask dashes for the visible dashed stroke.
                path.style.transition = 'none';
                path.style.strokeDasharray = '';
                path.style.strokeDashoffset = '0';
                path.classList.add('is-drawn');
            }, durationMs + 20);
        }, delayMs);
    }

    function layoutMap(map, animate) {
        var svg = map.querySelector('[data-connection-svg]');
        var linesGroup = map.querySelector('[data-connection-lines]');
        var endsGroup = map.querySelector('[data-connection-ends]');
        var hubEl = map.querySelector('[data-connection-hub]');
        var nodes = map.querySelectorAll('[data-connection-node]');

        if (!svg || !linesGroup || !endsGroup || !hubEl || !nodes.length) {
            return;
        }

        var width = Math.max(1, map.clientWidth);
        var height = Math.max(1, map.clientHeight);

        svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
        svg.setAttribute('width', String(width));
        svg.setAttribute('height', String(height));

        clearGroup(linesGroup);
        clearGroup(endsGroup);

        var hub = relativeBox(hubEl, map);
        var hubRadius = Math.min(hub.width, hub.height) / 2;
        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var shouldAnimate = !!animate && !reduceMotion && !map.classList.contains('is-traced');

        nodes.forEach(function (nodeEl, index) {
            var node = relativeBox(nodeEl, map);
            var from = pointOnCircle(hub.cx, hub.cy, hubRadius, node.cx, node.cy);
            var to = pointOnRectToward(node, hub.cx, hub.cy);
            var d = curvedPath(from, to, hub);

            var path = document.createElementNS(SVG_NS, 'path');
            path.setAttribute('class', 'tl-connection-map__connector');
            path.setAttribute('d', d);
            linesGroup.appendChild(path);

            var end = document.createElementNS(SVG_NS, 'circle');
            end.setAttribute('class', 'tl-connection-map__endpoint');
            end.setAttribute('cx', String(round(to.x)));
            end.setAttribute('cy', String(round(to.y)));
            end.setAttribute('r', '4.5');
            endsGroup.appendChild(end);

            if (shouldAnimate) {
                end.style.opacity = '0';
                drawPath(path, DRAW_MS, index * STAGGER_MS);
                window.setTimeout(function () {
                    end.style.transition = 'opacity 0.25s ease-out';
                    end.style.opacity = '';
                    end.classList.add('is-visible');
                }, index * STAGGER_MS + DRAW_MS * 0.72);
            } else {
                revealPath(path);
                end.classList.add('is-visible');
            }
        });

        if (shouldAnimate) {
            map.classList.add('is-traced');
        } else {
            map.classList.add('is-ready');
        }
    }

    function initConnectionMap(map) {
        if (map.dataset.enhanced === 'true') {
            return;
        }

        map.dataset.enhanced = 'true';

        var start = function () {
            layoutMap(map, true);
        };

        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) {
                        return;
                    }

                    observer.disconnect();
                    window.requestAnimationFrame(function () {
                        window.requestAnimationFrame(start);
                    });
                });
            }, { threshold: 0.25 });

            observer.observe(map);
        } else {
            start();
        }

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                layoutMap(map, false);
            }, 160);
        });
    }

    function boot() {
        document.querySelectorAll('[data-connection-map]').forEach(initConnectionMap);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
