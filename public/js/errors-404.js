/**
 * TheraLink - 404 page
 * public/js/errors-404.js
 *
 * Covers:
 *   1. Realign the spine - a few vertebrae start out of line; drag them (mouse, touch, pen) or
 *      move them with the arrow keys until they snap home
 *   2. Go back - revealed only when there is somewhere to go back to
 *   3. Neck stretch - head-and-neck figure, countdown ring, auto-advancing steps, polite
 *      live announcements
 *
 * Without this script the spine renders aligned and nothing is interactive. Config comes from
 * data-* attributes on the page (config/not_found_page.php). Loaded with defer and the CSP nonce;
 * no inline handlers, no string timers, no dependencies. It never touches the page's links, so
 * the buttons work before and without it.
 */

(function () {
    'use strict';

    var reducedMotionQuery = window.matchMedia
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;

    function prefersReducedMotion() {
        return reducedMotionQuery !== null && reducedMotionQuery.matches;
    }

    function toArray(list) {
        return Array.prototype.slice.call(list);
    }

    function readInt(element, name, fallback, min, max) {
        var value = parseInt(element.getAttribute(name), 10);

        if (!isFinite(value)) {
            value = fallback;
        }

        return Math.max(min, Math.min(max, value));
    }

    /** Restarts a one-shot CSS animation class; reduced motion skips it entirely. */
    function replayClass(element, className) {
        if (prefersReducedMotion()) {
            return;
        }

        element.classList.remove(className);
        void element.getBoundingClientRect();
        element.classList.add(className);
    }

    function clearClassOnAnimationEnd(element, className) {
        element.addEventListener('animationend', function (event) {
            if (event.target === element) {
                element.classList.remove(className);
            }
        });
    }

    /* ==========================================================
       1. REALIGN THE SPINE
       Offsets are in the spine group's SVG user units. A loose
       vertebra is focusable and draggable. It settles home when a
       move passes within the snap distance of home (so a fast
       drag that sweeps across home still counts) or when it is
       released within the release distance. It then leaves the
       tab order and its two discs give a small pulse. Progress is
       announced only when a vertebra lands, never on each nudge.

       Pointer handling is delegated (pointerdown on the spine,
       move and release on the document), so it does not depend
       on pointer capture succeeding or on which element the
       release lands on.
       ========================================================== */
    var SETTLE_MS = 320;
    var KEY_MOVES = {
        ArrowLeft: [-1, 0],
        ArrowRight: [1, 0],
        ArrowUp: [0, -1],
        ArrowDown: [0, 1],
    };

    function initGame() {
        var root = document.querySelector('[data-nf-game]');
        var svg = root ? root.querySelector('[data-nf-spine-art]') : null;
        var spine = svg ? svg.querySelector('[data-nf-spine]') : null;
        var panel = root ? root.querySelector('[data-nf-game-panel]') : null;
        var progress = root ? root.querySelector('[data-nf-game-progress]') : null;
        var resetButton = root ? root.querySelector('[data-nf-game-reset]') : null;
        var help = document.getElementById('nf-game-help');
        var title = document.querySelector('[data-nf-title]');
        var message = document.querySelector('[data-nf-message]');
        var home = document.querySelector('[data-nf-home]');
        var live = document.querySelector('[data-nf-live]');

        if (!spine || !panel || !progress || !resetButton || !help || !title || !message || !home
            || typeof svg.createSVGPoint !== 'function' || typeof spine.getScreenCTM !== 'function') {
            return;
        }

        var vertebrae = toArray(spine.querySelectorAll('[data-nf-vertebra]'));
        var discs = toArray(spine.querySelectorAll('[data-nf-disc]'));

        if (vertebrae.length === 0) {
            return;
        }

        var minOffset = readInt(root, 'data-min-offset', 18, 2, 80);
        var settings = {
            count: readInt(root, 'data-displaced-count', 4, 1, Math.ceil(vertebrae.length / 2)),
            minOffset: minOffset,
            maxOffset: readInt(root, 'data-max-offset', 30, minOffset, 80),
            snap: readInt(root, 'data-snap-distance', 7, 1, 40),
            // Below the smallest starting offset, so a press and release without a drag never counts.
            release: readInt(root, 'data-release-snap-distance', 12, 1, Math.max(1, minOffset - 1)),
            step: readInt(root, 'data-key-step', 4, 1, 40),
            idleMs: readInt(root, 'data-idle-hint-seconds', 4, 1, 120) * 1000,
        };
        var bound = settings.maxOffset + 30;
        var anchor = vertebrae[vertebrae.length - 1].nextSibling;
        var offsets = vertebrae.map(function () {
            return { x: 0, y: 0, loose: false };
        });
        var originalTitle = title.textContent;
        var originalMessage = message.textContent;
        var spineLabel = svg.getAttribute('aria-labelledby');
        var total = 0;
        var aligned = 0;
        var drag = null;
        var idleTimer = 0;
        var hintShown = false;

        function announce(text) {
            if (live) {
                live.textContent = text;
            }
        }

        function setOffset(index, x, y) {
            offsets[index].x = x;
            offsets[index].y = y;
            vertebrae[index].style.transform = 'translate(' + x.toFixed(2) + 'px, ' + y.toFixed(2) + 'px)';
        }

        function looseIndexes() {
            return offsets.reduce(function (list, offset, index) {
                return offset.loose ? list.concat(index) : list;
            }, []);
        }

        function setLoose(index, loose) {
            var element = vertebrae[index];

            offsets[index].loose = loose;
            element.classList.toggle('is-displaced', loose);

            if (loose) {
                element.setAttribute('tabindex', '0');
                element.setAttribute('role', 'button');
                element.setAttribute('aria-label', element.getAttribute('data-region')
                    + ' vertebra, out of place. Use arrow keys to move it back into line.');
                element.setAttribute('aria-describedby', help.id);
            } else {
                ['tabindex', 'role', 'aria-label', 'aria-describedby'].forEach(function (name) {
                    element.removeAttribute(name);
                });
            }
        }

        function setPlaying(playing) {
            if (playing) {
                svg.setAttribute('role', 'group');
                svg.removeAttribute('aria-labelledby');
                svg.setAttribute('aria-label', 'Spine with ' + total + ' vertebrae out of place');
            } else {
                svg.setAttribute('role', 'img');
                svg.removeAttribute('aria-label');
                svg.setAttribute('aria-labelledby', spineLabel);
            }
        }

        function showProgress() {
            progress.textContent = aligned === total
                ? 'All ' + total + ' aligned.'
                : aligned + ' of ' + total + ' aligned';
        }

        /* Spread across regions (lower back first), at least two apart, so hit areas never overlap. */
        function pickLoose() {
            var regions = ['Lumbar', 'Thoracic', 'Cervical'];
            var chosen = [];
            var attempts = 0;

            while (chosen.length < settings.count && attempts < settings.count * 3) {
                var region = regions[attempts % regions.length];
                var candidates = vertebrae.reduce(function (list, element, index) {
                    var clear = chosen.every(function (picked) {
                        return Math.abs(picked - index) > 2;
                    });

                    return element.getAttribute('data-region') === region && clear ? list.concat(index) : list;
                }, []);

                if (candidates.length > 0) {
                    chosen.push(candidates[Math.floor(Math.random() * candidates.length)]);
                }

                attempts += 1;
            }

            return chosen.sort(function (a, b) {
                return a - b;
            });
        }

        function clearIdle() {
            if (idleTimer) {
                window.clearTimeout(idleTimer);
                idleTimer = 0;
            }
        }

        function showHint() {
            idleTimer = 0;
            var loose = looseIndexes().filter(function (index) {
                return !drag || drag.index !== index;
            });

            if (hintShown || loose.length === 0 || prefersReducedMotion()) {
                return;
            }

            hintShown = true;
            replayClass(vertebrae[loose[0]], 'is-wobbling');
        }

        function armIdle() {
            clearIdle();

            if (!hintShown && aligned < total && !prefersReducedMotion()) {
                idleTimer = window.setTimeout(showHint, settings.idleMs);
            }
        }

        function noteInteraction() {
            if (!hintShown) {
                armIdle();
            }
        }

        function complete(fromKeyboard) {
            clearIdle();
            setPlaying(false);
            title.textContent = 'Much better.';
            message.textContent = 'Spine aligned. Now let\'s get you back on track.';
            home.classList.add('is-glowing');
            replayClass(spine, 'is-straightening');
            announce('Much better. Spine aligned. Now let\'s get you back on track.');

            if (fromKeyboard) {
                title.focus();
            }
        }

        function snapHome(index, fromKeyboard) {
            var element = vertebrae[index];

            if (!prefersReducedMotion()) {
                element.classList.add('is-settling');
                window.setTimeout(function () {
                    element.classList.remove('is-settling');
                }, SETTLE_MS);
            }

            setOffset(index, 0, 0);
            setLoose(index, false);
            aligned += 1;
            showProgress();

            [discs[index - 1], discs[index]].forEach(function (disc) {
                if (disc) {
                    replayClass(disc, 'is-pulsing');
                }
            });

            if (aligned === total) {
                complete(fromKeyboard);

                return;
            }

            if (fromKeyboard) {
                var next = looseIndexes();
                var after = next.filter(function (candidate) {
                    return candidate > index;
                });

                vertebrae[after.length > 0 ? after[0] : next[0]].focus();
            }
        }

        /* Closest the straight move from (x0, y0) to (x1, y1) comes to home (0, 0). */
        function closestToHome(x0, y0, x1, y1) {
            var dx = x1 - x0;
            var dy = y1 - y0;
            var lengthSquared = dx * dx + dy * dy;
            var t = lengthSquared === 0 ? 1 : Math.max(0, Math.min(1, -(x0 * dx + y0 * dy) / lengthSquared));

            return Math.sqrt(Math.pow(x0 + t * dx, 2) + Math.pow(y0 + t * dy, 2));
        }

        function moveTo(index, x, y, fromKeyboard) {
            x = Math.max(-bound, Math.min(bound, x));
            y = Math.max(-bound, Math.min(bound, y));

            if (closestToHome(offsets[index].x, offsets[index].y, x, y) <= settings.snap) {
                snapHome(index, fromKeyboard);

                return true;
            }

            setOffset(index, x, y);

            return false;
        }

        function toSpinePoint(event) {
            var matrix = spine.getScreenCTM();
            var point = svg.createSVGPoint();

            point.x = event.clientX;
            point.y = event.clientY;

            return matrix ? point.matrixTransform(matrix.inverse()) : point;
        }

        function endDrag() {
            if (!drag) {
                return;
            }

            var element = vertebrae[drag.index];

            element.classList.remove('is-dragging');

            if (element.hasPointerCapture && element.hasPointerCapture(drag.pointerId)) {
                element.releasePointerCapture(drag.pointerId);
            }

            drag = null;
        }

        function release(event, canSnap) {
            if (!drag || drag.pointerId !== event.pointerId) {
                return;
            }

            var index = drag.index;

            endDrag();

            if (canSnap && offsets[index].loose
                && Math.sqrt(offsets[index].x * offsets[index].x + offsets[index].y * offsets[index].y) <= settings.release) {
                snapHome(index, false);
            }

            noteInteraction();
        }

        function looseIndexFor(target) {
            var element = target && typeof target.closest === 'function' ? target.closest('[data-nf-vertebra]') : null;
            var index = element ? vertebrae.indexOf(element) : -1;

            return index >= 0 && offsets[index].loose ? index : -1;
        }

        function scramble() {
            endDrag();
            clearIdle();
            hintShown = false;

            // Back to drawing order, then the loose ones last so they sit above everything else,
            // the sacrum included (a loose L5 can overlap it).
            vertebrae.forEach(function (element, index) {
                element.classList.remove('is-settling', 'is-wobbling', 'is-dragging');
                setLoose(index, false);
                setOffset(index, 0, 0);
                spine.insertBefore(element, anchor);
            });

            var picked = pickLoose();

            picked.forEach(function (index) {
                var distance = settings.minOffset + Math.random() * (settings.maxOffset - settings.minOffset);

                setOffset(index, Math.random() < 0.5 ? -distance : distance, 0);
                setLoose(index, true);
                spine.appendChild(vertebrae[index]);
            });

            total = picked.length;
            aligned = 0;
            spine.classList.remove('is-straightening');
            home.classList.remove('is-glowing');
            title.textContent = originalTitle;
            message.textContent = originalMessage;
            setPlaying(total > 0);
            showProgress();
            armIdle();
        }

        vertebrae.forEach(function (element) {
            element.addEventListener('animationend', function (event) {
                if (event.target.classList.contains('nf-vertebra__bone')) {
                    element.classList.remove('is-wobbling');
                }
            });
        });

        spine.addEventListener('pointerdown', function (event) {
            var index = looseIndexFor(event.target);

            if (index < 0 || drag || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }

            var element = vertebrae[index];

            event.preventDefault();
            noteInteraction();
            element.classList.remove('is-wobbling');
            element.classList.add('is-dragging');
            drag = {
                index: index,
                pointerId: event.pointerId,
                start: toSpinePoint(event),
                x: offsets[index].x,
                y: offsets[index].y,
            };

            // Capture keeps the drag smooth when the pointer outruns the vertebra. It is optional:
            // the document listeners below still see the move and the release without it.
            try {
                element.setPointerCapture(event.pointerId);
            } catch (error) {
                // The pointer is no longer active (released before this ran); the release ends the drag.
            }
        });

        // touch-action has no effect on SVG children, so without this a touch drag on a loose
        // vertebra can start a page pan, and the browser then cancels the pointer mid-drag.
        spine.addEventListener('touchstart', function (event) {
            if (looseIndexFor(event.target) >= 0) {
                event.preventDefault();
            }
        }, { passive: false });

        document.addEventListener('pointermove', function (event) {
            if (!drag || drag.pointerId !== event.pointerId) {
                return;
            }

            var point = toSpinePoint(event);

            if (moveTo(drag.index, drag.x + point.x - drag.start.x, drag.y + point.y - drag.start.y, false)) {
                endDrag();
            }
        });

        document.addEventListener('pointerup', function (event) {
            release(event, true);
        });

        document.addEventListener('pointercancel', function (event) {
            release(event, false);
        });

        spine.addEventListener('keydown', function (event) {
            var move = KEY_MOVES[event.key];
            var index = looseIndexFor(event.target);

            if (!move || index < 0) {
                return;
            }

            event.preventDefault();
            noteInteraction();
            moveTo(
                index,
                offsets[index].x + move[0] * settings.step,
                offsets[index].y + move[1] * settings.step,
                true
            );
        });

        discs.forEach(function (disc) {
            clearClassOnAnimationEnd(disc, 'is-pulsing');
        });
        clearClassOnAnimationEnd(spine, 'is-straightening');

        resetButton.addEventListener('click', scramble);

        panel.hidden = false;
        scramble();
    }

    /* ==========================================================
       2. GO BACK
       Hidden (not focusable) unless this tab has history or the
       visitor came from another page on this site.
       ========================================================== */
    function hasSameOriginReferrer() {
        if (!document.referrer) {
            return false;
        }

        try {
            return new URL(document.referrer).origin === window.location.origin;
        } catch (error) {
            return false;
        }
    }

    function initGoBack() {
        var button = document.querySelector('[data-nf-back]');

        if (!button) {
            return;
        }

        if (window.history.length > 1 || hasSameOriginReferrer()) {
            button.hidden = false;
            button.addEventListener('click', function () {
                window.history.back();
            });
        }
    }

    /* ==========================================================
       3. NECK STRETCH
       Opening starts the countdown and moves focus to the panel
       heading. The four steps split the duration evenly; the
       figure takes each step's pose (data-step drives the CSS).
       Stop, Close and Escape end it and return focus to the
       trigger. Only step changes and completion are announced,
       never each second.
       ========================================================== */
    var RING_CIRCUMFERENCE = 2 * Math.PI * 52;
    var TICK_MS = 250;

    function initStretch() {
        var root = document.querySelector('[data-nf-stretch]');
        var live = document.querySelector('[data-nf-live]');

        if (!root) {
            return;
        }

        var toggle = root.querySelector('[data-nf-stretch-toggle]');
        var panel = document.getElementById(toggle ? toggle.getAttribute('aria-controls') : '');
        var heading = panel ? panel.querySelector('h2') : null;
        var figure = root.querySelector('[data-nf-figure]');
        var ring = root.querySelector('[data-nf-ring]');
        var count = root.querySelector('[data-nf-count]');
        var steps = toArray(root.querySelectorAll('[data-nf-step]'));
        var done = root.querySelector('[data-nf-done]');
        var stopButton = root.querySelector('[data-nf-stop]');
        var restartButton = root.querySelector('[data-nf-restart]');

        if (!toggle || !panel || !figure || !ring || !count || steps.length === 0 || !stopButton || !restartButton) {
            return;
        }

        var seconds = parseInt(root.getAttribute('data-stretch-seconds'), 10);
        var durationMs = (isFinite(seconds) && seconds > 0 ? seconds : 20) * 1000;
        var stepMs = durationMs / steps.length;
        var timer = 0;
        var startedAt = 0;
        var currentStep = -1;

        figure.style.setProperty('--nf-step-ms', Math.round(stepMs) + 'ms');

        function announce(message) {
            if (live) {
                live.textContent = message;
            }
        }

        function stepText(step, selector) {
            var part = step.querySelector(selector);

            return part ? part.textContent.trim() : '';
        }

        function setStep(index) {
            if (index === currentStep) {
                return;
            }

            currentStep = index;
            steps.forEach(function (step, i) {
                if (i === index) {
                    step.setAttribute('aria-current', 'step');
                } else {
                    step.removeAttribute('aria-current');
                }
            });

            // Re-adding the attribute after a reflow restarts the pose animation.
            figure.removeAttribute('data-step');

            if (index >= 0) {
                void figure.getBoundingClientRect();
                figure.setAttribute('data-step', steps[index].getAttribute('data-nf-step'));
                announce('Step ' + (index + 1) + ' of ' + steps.length + ', '
                    + stepText(steps[index], '.nf-steps__name') + ': ' + stepText(steps[index], '.nf-steps__text'));
            }
        }

        function draw(elapsedMs) {
            var remainingSeconds = Math.max(0, Math.ceil((durationMs - elapsedMs) / 1000));
            // Reduced motion: the ring moves in whole-second steps with no transition.
            var progressMs = prefersReducedMotion()
                ? durationMs - remainingSeconds * 1000
                : elapsedMs;
            var fraction = Math.max(0, Math.min(1, progressMs / durationMs));

            ring.style.strokeDashoffset = (RING_CIRCUMFERENCE * fraction).toFixed(2);
            count.textContent = String(remainingSeconds);
        }

        function clearTimer() {
            if (timer) {
                window.clearInterval(timer);
                timer = 0;
            }
        }

        function finish() {
            clearTimer();
            draw(durationMs);
            setStep(-1);
            done.hidden = false;
            stopButton.textContent = 'Close';
            restartButton.hidden = false;
            announce('Stretch complete. Nice work.');
        }

        function tick() {
            var elapsed = Date.now() - startedAt;

            if (elapsed >= durationMs) {
                finish();
                return;
            }

            draw(elapsed);
            setStep(Math.min(steps.length - 1, Math.floor(elapsed / stepMs)));
        }

        function start() {
            clearTimer();
            currentStep = -1;
            done.hidden = true;
            restartButton.hidden = true;
            stopButton.textContent = 'Stop';
            startedAt = Date.now();
            draw(0);
            setStep(0);
            timer = window.setInterval(tick, TICK_MS);
        }

        function open() {
            panel.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            start();

            if (heading) {
                heading.focus();
            }
        }

        function close() {
            clearTimer();
            setStep(-1);
            panel.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        }

        function isOpen() {
            return !panel.hidden;
        }

        function stopAndClose() {
            var wasRunning = timer !== 0;

            close();

            if (wasRunning) {
                announce('Stretch stopped.');
            }
        }

        root.hidden = false;

        toggle.addEventListener('click', function () {
            if (isOpen()) {
                stopAndClose();
            } else {
                open();
            }
        });

        stopButton.addEventListener('click', stopAndClose);

        restartButton.addEventListener('click', function () {
            start();

            if (heading) {
                heading.focus();
            }
        });

        document.addEventListener('keydown', function (event) {
            if ((event.key === 'Escape' || event.key === 'Esc') && isOpen()) {
                event.preventDefault();
                stopAndClose();
            }
        });
    }

    function init() {
        initGame();
        initGoBack();
        initStretch();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
