/**
 * TheraLink - 404 page
 * public/js/errors-404.js
 *
 * Covers:
 *   1. Realign the spine - six vertebrae wait, turned, in a shuffled tray beside the spine; turn
 *      each upright (tap, R or Space) and move it into its own gap (drag, or arrow keys and Enter)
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
       A few vertebrae (two per region by default) are lifted out
       of the spine and scattered, each turned 90, 180 or 270
       degrees, in a tray beside it. Their homes stay behind as
       dashed outlines (slots) with no labels. The tray order is
       shuffled on every load so that no bone sits level with its
       own slot.

       A loose bone is a focusable button. Tap or click turns it a
       quarter turn; dragging moves it. On release it lands only if
       it is upright and its centre is within the snap distance of
       its own slot; anywhere else (another slot, empty space) it
       shakes and glides back to its tray spot. Keyboard: R or
       Space turns it (Shift+R turns it back), the arrow keys move
       it (Shift for bigger steps), Enter drops it where it is and
       Escape sends it back to the tray. Progress is announced only
       when a bone lands.

       Pieces are moved with the SVG transform attribute
       (translate, then rotate about the piece's own centre), all
       in the spine's user units; small requestAnimationFrame tweens
       animate turns, returns and landings, and are skipped under
       prefers-reduced-motion. Pointer handling is delegated
       (pointerdown on the svg, move and release on the document),
       so it does not depend on pointer capture succeeding.
       ========================================================== */
    var SVG_NS = 'http://www.w3.org/2000/svg';
    // The spine drawing alone is "47 10 140 391"; the tray adds a column on its left (the back of the body).
    var PLAY_VIEWBOX = { x: -36, y: 10, width: 223, height: 391 };
    var TRAY = { x: -31, y: 14, width: 72, height: 383 };
    // A slot whose tray spot is closer than this (vertically) to the slot itself counts as "next to it".
    var TRAY_MIN_GAP = 64;
    var TAP_SLOP_PX = 6;
    var TURN_MS = 200;
    var RETURN_MS = 420;
    var SETTLE_MS = 280;
    var KEY_MOVES = {
        ArrowLeft: [-1, 0],
        ArrowRight: [1, 0],
        ArrowUp: [0, -1],
        ArrowDown: [0, 1],
    };

    function easeOut(t) {
        return 1 - Math.pow(1 - t, 3);
    }

    /* Overshoots a little before settling: the "bounce" back into the tray. */
    function easeOutBack(t) {
        var c1 = 1.4;

        return 1 + (c1 + 1) * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
    }

    function normalizeTurn(degrees) {
        return ((degrees % 360) + 360) % 360;
    }

    function shuffle(list) {
        var copy = list.slice();

        for (var i = copy.length - 1; i > 0; i -= 1) {
            var j = Math.floor(Math.random() * (i + 1));
            var swap = copy[i];

            copy[i] = copy[j];
            copy[j] = swap;
        }

        return copy;
    }

    /* Centre of a vertebra at home, in spine units: its transform origin plus the middle of its hit area. */
    function pieceCentre(element) {
        var home = element.firstElementChild;
        var hit = element.querySelector('.nf-vertebra__hit');
        var match = home ? /translate\(\s*([-\d.]+)[\s,]+([-\d.]+)\s*\)\s*(?:rotate\(\s*([-\d.]+)\s*\))?/.exec(home.getAttribute('transform') || '') : null;

        if (!match) {
            return { x: 0, y: 0 };
        }

        var angle = (parseFloat(match[3] || '0') * Math.PI) / 180;
        var localX = hit ? parseFloat(hit.getAttribute('x')) + parseFloat(hit.getAttribute('width')) / 2 : 0;

        return {
            x: parseFloat(match[1]) + Math.cos(angle) * localX,
            y: parseFloat(match[2]) + Math.sin(angle) * localX,
        };
    }

    function initGame() {
        var root = document.querySelector('[data-nf-game]');
        var svg = root ? root.querySelector('[data-nf-spine-art]') : null;
        var spine = svg ? svg.querySelector('[data-nf-spine]') : null;
        var panel = root ? root.querySelector('[data-nf-game-panel]') : null;
        var progress = root ? root.querySelector('[data-nf-game-progress]') : null;
        var resetButton = root ? root.querySelector('[data-nf-game-reset]') : null;
        var countLabel = root ? root.querySelector('[data-nf-game-count]') : null;
        var keysHint = document.getElementById('nf-game-keys');
        var title = document.querySelector('[data-nf-title]');
        var message = document.querySelector('[data-nf-message]');
        var home = document.querySelector('[data-nf-home]');
        var live = document.querySelector('[data-nf-live]');

        if (!spine || !panel || !progress || !resetButton || !countLabel || !keysHint || !title || !message || !home
            || typeof svg.createSVGPoint !== 'function' || typeof spine.getScreenCTM !== 'function') {
            return;
        }

        var vertebrae = toArray(spine.querySelectorAll('[data-nf-vertebra]'));
        var discs = toArray(spine.querySelectorAll('[data-nf-disc]'));

        if (vertebrae.length === 0) {
            return;
        }

        var settings = {
            count: readInt(root, 'data-displaced-count', 6, 1, Math.min(8, Math.ceil(vertebrae.length / 2))),
            snap: readInt(root, 'data-snap-distance', 9, 1, 40),
            step: readInt(root, 'data-key-step', 4, 1, 40),
            idleMs: readInt(root, 'data-idle-hint-seconds', 4, 1, 120) * 1000,
        };
        var anchor = vertebrae[vertebrae.length - 1].nextSibling;
        var centres = vertebrae.map(pieceCentre);
        var pieces = vertebrae.map(function () {
            return { x: 0, y: 0, turn: 0, goal: 0, loose: false, tray: { x: 0, y: 0 }, tween: 0, badge: null };
        });
        var trayLayer = document.createElementNS(SVG_NS, 'rect');
        var slotLayer = document.createElementNS(SVG_NS, 'g');
        var slots = [];
        var originalViewBox = svg.getAttribute('viewBox');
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
                live.textContent = '';
                live.textContent = text;
            }
        }

        function render(index) {
            var piece = pieces[index];
            var centre = centres[index];

            if (piece.x === 0 && piece.y === 0 && piece.turn === 0 && !piece.loose) {
                vertebrae[index].removeAttribute('transform');
            } else {
                vertebrae[index].setAttribute('transform', 'translate(' + piece.x.toFixed(2) + ' ' + piece.y.toFixed(2)
                    + ') rotate(' + piece.turn.toFixed(2) + ' ' + centre.x.toFixed(2) + ' ' + centre.y.toFixed(2) + ')');
            }

            // The badge counter-rotates so its arrow always reads the same way up.
            if (piece.badge) {
                piece.badge.setAttribute('transform', 'rotate(' + (-piece.turn).toFixed(2) + ' ' + centre.x.toFixed(2) + ' '
                    + centre.y.toFixed(2) + ') translate(' + (centre.x + 15).toFixed(2) + ' ' + (centre.y - 13).toFixed(2) + ')');
            }
        }

        function stopTween(index) {
            if (pieces[index].tween) {
                window.cancelAnimationFrame(pieces[index].tween);
                pieces[index].tween = 0;
            }
        }

        /* Moves and turns a piece to the target, animated unless reduced motion asks otherwise. */
        function animateTo(index, target, duration, easing, done) {
            var piece = pieces[index];
            var from = { x: piece.x, y: piece.y, turn: piece.turn };

            stopTween(index);
            piece.goal = target.turn;

            if (prefersReducedMotion() || typeof window.requestAnimationFrame !== 'function' || duration <= 0) {
                piece.x = target.x;
                piece.y = target.y;
                piece.turn = target.turn;
                render(index);

                if (done) {
                    done();
                }

                return;
            }

            var startedAt = 0;

            function frame(now) {
                if (!startedAt) {
                    startedAt = now;
                }

                var t = Math.min(1, (now - startedAt) / duration);
                var k = easing(t);

                piece.x = from.x + (target.x - from.x) * k;
                piece.y = from.y + (target.y - from.y) * k;
                piece.turn = from.turn + (target.turn - from.turn) * k;
                render(index);

                if (t < 1) {
                    piece.tween = window.requestAnimationFrame(frame);
                } else {
                    piece.tween = 0;

                    if (done) {
                        done();
                    }
                }
            }

            piece.tween = window.requestAnimationFrame(frame);
        }

        function looseIndexes() {
            return pieces.reduce(function (list, piece, index) {
                return piece.loose ? list.concat(index) : list;
            }, []);
        }

        /* Where the piece is heading, so a turn still in flight already counts. */
        function describe(index) {
            var degrees = normalizeTurn(Math.round(pieces[index].goal));

            return degrees === 0 ? 'upright' : 'turned ' + degrees + ' degrees';
        }

        function labelPiece(index) {
            vertebrae[index].setAttribute('aria-label', 'Loose bone, ' + describe(index) + '.');
        }

        function makeBadge() {
            var badge = document.createElementNS(SVG_NS, 'g');
            var circle = document.createElementNS(SVG_NS, 'circle');
            var arrow = document.createElementNS(SVG_NS, 'path');

            badge.setAttribute('class', 'nf-piece-badge');
            circle.setAttribute('r', '5');
            arrow.setAttribute('d', 'M2.3 -1.6A2.7 2.7 0 1 0 2.4 1.4M2.3 -1.6L2.6 -3.6M2.3 -1.6L0.4 -1.2');
            badge.appendChild(circle);
            badge.appendChild(arrow);

            return badge;
        }

        function setLoose(index, loose) {
            var element = vertebrae[index];
            var piece = pieces[index];

            piece.loose = loose;
            element.classList.toggle('is-displaced', loose);

            if (loose) {
                if (!piece.badge) {
                    piece.badge = makeBadge();
                }

                element.appendChild(piece.badge);
                element.setAttribute('tabindex', '0');
                element.setAttribute('role', 'button');
                element.setAttribute('aria-roledescription', 'puzzle piece');
                element.setAttribute('aria-describedby', keysHint.id);
                labelPiece(index);
            } else {
                if (piece.badge && piece.badge.parentNode) {
                    piece.badge.parentNode.removeChild(piece.badge);
                }

                ['tabindex', 'role', 'aria-roledescription', 'aria-label', 'aria-describedby'].forEach(function (name) {
                    element.removeAttribute(name);
                });
            }
        }

        /* Dashed outline of the vertebra at home: its body and arch, behind every vertebra. */
        function addSlot(index) {
            var homeGroup = vertebrae[index].firstElementChild;
            var slot = document.createElementNS(SVG_NS, 'g');

            slot.setAttribute('class', 'nf-slot');
            slot.setAttribute('transform', homeGroup.getAttribute('transform'));
            toArray(homeGroup.querySelectorAll('.nf-vertebra__arch, .nf-vertebra__body')).forEach(function (shape) {
                var copy = document.createElementNS(SVG_NS, 'path');

                copy.setAttribute('d', shape.getAttribute('d'));
                slot.appendChild(copy);
            });
            slotLayer.appendChild(slot);
            slots[index] = slot;
        }

        function removeSlot(index) {
            if (slots[index]) {
                slotLayer.removeChild(slots[index]);
                slots[index] = null;
            }
        }

        function setPlaying(playing) {
            if (playing) {
                svg.setAttribute('role', 'group');
                svg.removeAttribute('aria-labelledby');
                svg.setAttribute('aria-label', 'Spine with ' + total + ' empty gaps and a tray of ' + total + ' loose bones');
            } else {
                svg.setAttribute('role', 'img');
                svg.removeAttribute('aria-label');
                svg.setAttribute('aria-labelledby', spineLabel);
            }
        }

        function showProgress() {
            progress.textContent = aligned === total
                ? 'All ' + total + ' in place.'
                : aligned + ' of ' + total + ' in place';
        }

        /* Round-robin over the regions (lower back first), never two neighbours, so slots stay distinct. */
        function pickLoose() {
            var regions = ['Lumbar', 'Thoracic', 'Cervical'];
            var chosen = [];
            var attempts = 0;

            while (chosen.length < settings.count && attempts < settings.count * 4) {
                var region = regions[attempts % regions.length];
                var candidates = vertebrae.reduce(function (list, element, index) {
                    var clear = chosen.every(function (picked) {
                        return Math.abs(picked - index) > 1;
                    });

                    return element.getAttribute('data-region') === region && clear ? list.concat(index) : list;
                }, []);

                if (candidates.length > 0) {
                    chosen.push(candidates[Math.floor(Math.random() * candidates.length)]);
                }

                attempts += 1;
            }

            return chosen;
        }

        /*
         * Tray spots, one per piece, top to bottom. Shuffles until no piece sits level with its own slot
         * (the best of a bounded number of tries otherwise). Returns the picked indexes in tray order.
         */
        function layOutTray(picked) {
            var cell = TRAY.height / picked.length;
            var spots = picked.map(function (unused, slot) {
                return { x: TRAY.x + TRAY.width / 2, y: TRAY.y + cell * (slot + 0.5) };
            });
            var best = null;
            var bestScore = -1;

            for (var attempt = 0; attempt < 400 && bestScore < TRAY_MIN_GAP; attempt += 1) {
                var order = shuffle(picked);
                var score = order.reduce(function (lowest, index, slot) {
                    return Math.min(lowest, Math.abs(spots[slot].y - centres[index].y));
                }, Infinity);

                if (score > bestScore) {
                    best = order;
                    bestScore = score;
                }
            }

            best.forEach(function (index, slot) {
                // A little jitter so the tray looks scattered rather than stacked.
                var jitterX = (Math.random() - 0.5) * 10;
                var jitterY = (Math.random() - 0.5) * Math.min(8, cell * 0.12);

                pieces[index].tray = {
                    x: spots[slot].x + jitterX - centres[index].x,
                    y: spots[slot].y + jitterY - centres[index].y,
                };
            });

            return best;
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
            showTray(false);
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
            // Upright already; drop whole turns so the landing does not spin.
            stopTween(index);
            pieces[index].turn = 0;
            setLoose(index, false);
            animateTo(index, { x: 0, y: 0, turn: 0 }, SETTLE_MS, easeOut, function () {
                render(index);
            });
            removeSlot(index);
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

                if (next.length > 0) {
                    vertebrae[next[0]].focus();
                }
            }
        }

        function backToTray(index, shake) {
            var piece = pieces[index];

            if (shake) {
                replayClass(vertebrae[index], 'is-shaking');
            }

            animateTo(index, { x: piece.tray.x, y: piece.tray.y, turn: piece.goal }, RETURN_MS, easeOutBack);
        }

        function distanceToSlot(index, slotIndex) {
            var piece = pieces[index];
            var dx = centres[index].x + piece.x - centres[slotIndex].x;
            var dy = centres[index].y + piece.y - centres[slotIndex].y;

            return Math.sqrt(dx * dx + dy * dy);
        }

        /* Lands the piece if it is upright over its own slot; otherwise it shakes and goes back to the tray. */
        function drop(index, fromKeyboard) {
            var piece = pieces[index];
            var upright = normalizeTurn(Math.round(piece.goal)) === 0;

            if (upright && distanceToSlot(index, index) <= settings.snap) {
                snapHome(index, fromKeyboard);

                return;
            }

            var overASlot = looseIndexes().some(function (slotIndex) {
                return distanceToSlot(index, slotIndex) <= settings.snap * 1.5;
            });

            backToTray(index, true);

            if (overASlot) {
                announce('That bone does not fit there. It went back to the tray.');
            } else if (fromKeyboard) {
                announce('Back in the tray.');
            }
        }

        /* A quarter turn clockwise (direction 1) or back (-1), from wherever the last turn was heading. */
        function turn(index, direction) {
            var piece = pieces[index];
            var target = piece.goal + direction * 90;

            // Keep the numbers small without a visible jump: whole turns look identical.
            if (Math.abs(target) >= 720) {
                var shift = 360 * Math.sign(target);

                piece.turn -= shift;
                target -= shift;
            }

            animateTo(index, { x: piece.x, y: piece.y, turn: target }, TURN_MS, easeOut);
            labelPiece(index);
            announce(describe(index) === 'upright' ? 'Upright.' : 'Turned ' + normalizeTurn(target) + ' degrees.');
        }

        /* Keeps the piece's centre inside the drawing. */
        function clampMove(index, x, y) {
            var centre = centres[index];
            var margin = 6;

            return {
                x: Math.max(PLAY_VIEWBOX.x + margin - centre.x, Math.min(PLAY_VIEWBOX.x + PLAY_VIEWBOX.width - margin - centre.x, x)),
                y: Math.max(PLAY_VIEWBOX.y + margin - centre.y, Math.min(PLAY_VIEWBOX.y + PLAY_VIEWBOX.height - margin - centre.y, y)),
            };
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
                return null;
            }

            var ended = drag;
            var element = vertebrae[drag.index];

            element.classList.remove('is-dragging');

            if (element.hasPointerCapture && element.hasPointerCapture(drag.pointerId)) {
                element.releasePointerCapture(drag.pointerId);
            }

            drag = null;

            return ended;
        }

        function looseIndexFor(target) {
            var element = target && typeof target.closest === 'function' ? target.closest('[data-nf-vertebra]') : null;
            var index = element ? vertebrae.indexOf(element) : -1;

            return index >= 0 && pieces[index].loose ? index : -1;
        }

        /* The tray needs room beside the spine; once the spine is complete it goes and the drawing is centred again. */
        function showTray(visible) {
            svg.classList.toggle('has-tray', visible);
            svg.setAttribute('viewBox', visible
                ? PLAY_VIEWBOX.x + ' ' + PLAY_VIEWBOX.y + ' ' + PLAY_VIEWBOX.width + ' ' + PLAY_VIEWBOX.height
                : originalViewBox);

            if (visible && !trayLayer.parentNode) {
                svg.insertBefore(trayLayer, spine);
            } else if (!visible && trayLayer.parentNode) {
                trayLayer.parentNode.removeChild(trayLayer);
            }
        }

        function scramble() {
            endDrag();
            clearIdle();
            hintShown = false;

            // Back to drawing order and home, every slot cleared.
            vertebrae.forEach(function (element, index) {
                stopTween(index);
                element.classList.remove('is-wobbling', 'is-dragging', 'is-shaking', 'is-placed');
                setLoose(index, false);
                pieces[index].x = 0;
                pieces[index].y = 0;
                pieces[index].turn = 0;
                pieces[index].goal = 0;
                render(index);
                removeSlot(index);
                spine.insertBefore(element, anchor);
            });

            var picked = pickLoose();
            var trayOrder = picked.length > 0 ? layOutTray(picked) : [];

            // Appended in tray order (top to bottom): above everything else, and the Tab order follows the tray.
            trayOrder.forEach(function (index) {
                var piece = pieces[index];

                piece.x = piece.tray.x;
                piece.y = piece.tray.y;
                piece.turn = (1 + Math.floor(Math.random() * 3)) * 90;
                piece.goal = piece.turn;
                setLoose(index, true);
                render(index);
                addSlot(index);
                spine.appendChild(vertebrae[index]);
            });

            total = picked.length;
            countLabel.textContent = String(total);
            aligned = 0;
            spine.classList.remove('is-straightening');
            showTray(total > 0);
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
                    element.classList.remove('is-wobbling', 'is-shaking');
                }
            });
        });

        svg.addEventListener('pointerdown', function (event) {
            var index = looseIndexFor(event.target);

            if (index < 0 || drag || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }

            var element = vertebrae[index];

            event.preventDefault();
            noteInteraction();
            stopTween(index);
            element.classList.remove('is-wobbling', 'is-shaking');
            // On top of the other pieces while it is held.
            spine.appendChild(element);
            drag = {
                index: index,
                pointerId: event.pointerId,
                start: toSpinePoint(event),
                clientX: event.clientX,
                clientY: event.clientY,
                x: pieces[index].x,
                y: pieces[index].y,
                moved: false,
            };

            // Capture keeps the drag smooth when the pointer outruns the piece. It is optional:
            // the document listeners below still see the move and the release without it.
            try {
                element.setPointerCapture(event.pointerId);
            } catch (error) {
                // The pointer is no longer active (released before this ran); the release ends the drag.
            }
        });

        // touch-action has no effect on SVG children, so without this a touch drag on a loose
        // piece can start a page pan, and the browser then cancels the pointer mid-drag.
        svg.addEventListener('touchstart', function (event) {
            if (looseIndexFor(event.target) >= 0) {
                event.preventDefault();
            }
        }, { passive: false });

        document.addEventListener('pointermove', function (event) {
            if (!drag || drag.pointerId !== event.pointerId) {
                return;
            }

            if (!drag.moved) {
                if (Math.abs(event.clientX - drag.clientX) < TAP_SLOP_PX && Math.abs(event.clientY - drag.clientY) < TAP_SLOP_PX) {
                    return;
                }

                drag.moved = true;
                vertebrae[drag.index].classList.add('is-dragging');
            }

            var point = toSpinePoint(event);
            var next = clampMove(drag.index, drag.x + point.x - drag.start.x, drag.y + point.y - drag.start.y);

            pieces[drag.index].x = next.x;
            pieces[drag.index].y = next.y;
            render(drag.index);
        });

        document.addEventListener('pointerup', function (event) {
            if (!drag || drag.pointerId !== event.pointerId) {
                return;
            }

            var ended = endDrag();

            if (ended.moved) {
                drop(ended.index, false);
            } else {
                turn(ended.index, 1);
            }

            noteInteraction();
        });

        document.addEventListener('pointercancel', function (event) {
            if (!drag || drag.pointerId !== event.pointerId) {
                return;
            }

            var ended = endDrag();

            if (ended.moved) {
                backToTray(ended.index, false);
            }
        });

        svg.addEventListener('keydown', function (event) {
            var index = looseIndexFor(event.target);

            if (index < 0 || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }

            var move = KEY_MOVES[event.key];

            if (move) {
                var step = settings.step * (event.shiftKey ? 4 : 1);
                var next = clampMove(index, pieces[index].x + move[0] * step, pieces[index].y + move[1] * step);

                stopTween(index);
                pieces[index].x = next.x;
                pieces[index].y = next.y;
                render(index);
            } else if (event.key === 'r' || event.key === 'R' || event.key === ' ' || event.key === 'Spacebar') {
                turn(index, event.shiftKey && event.key !== ' ' ? -1 : 1);
            } else if (event.key === 'Enter') {
                drop(index, true);
            } else if (event.key === 'Escape' || event.key === 'Esc') {
                backToTray(index, false);
                announce('Back in the tray.');
            } else {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            noteInteraction();
        });

        discs.forEach(function (disc) {
            clearClassOnAnimationEnd(disc, 'is-pulsing');
        });
        clearClassOnAnimationEnd(spine, 'is-straightening');

        resetButton.addEventListener('click', function () {
            scramble();
            announce('Shuffled. ' + total + ' loose bones are back in the tray.');

            var loose = looseIndexes();

            if (loose.length > 0) {
                // The first piece in the tray (the Tab order follows it).
                vertebrae[loose.sort(function (a, b) {
                    return pieces[a].tray.y + centres[a].y - (pieces[b].tray.y + centres[b].y);
                })[0]].focus();
            }
        });

        trayLayer.setAttribute('class', 'nf-tray');
        trayLayer.setAttribute('aria-hidden', 'true');
        trayLayer.setAttribute('x', String(TRAY.x));
        trayLayer.setAttribute('y', String(TRAY.y));
        trayLayer.setAttribute('width', String(TRAY.width));
        trayLayer.setAttribute('height', String(TRAY.height));
        trayLayer.setAttribute('rx', '12');
        slotLayer.setAttribute('class', 'nf-slots');
        slotLayer.setAttribute('aria-hidden', 'true');
        spine.insertBefore(slotLayer, vertebrae[0]);
        resetButton.hidden = false;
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
       figure takes each step's pose (data-step drives the CSS) and
       the active step's instruction shows beside it. The toggle
       reads "Close stretch" while the panel is open; it and Escape
       end the stretch and return focus to the toggle. Only step
       changes and completion are announced, never each second.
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
        var label = root.querySelector('[data-nf-stretch-label]');
        var panel = document.getElementById(toggle ? toggle.getAttribute('aria-controls') : '');
        var heading = panel ? panel.querySelector('h2') : null;
        var figure = root.querySelector('[data-nf-figure]');
        var ring = root.querySelector('[data-nf-ring]');
        var count = root.querySelector('[data-nf-count]');
        var steps = toArray(root.querySelectorAll('[data-nf-step]'));
        var now = root.querySelector('[data-nf-now]');
        var nowName = root.querySelector('[data-nf-now-name]');
        var nowText = root.querySelector('[data-nf-now-text]');
        var done = root.querySelector('[data-nf-done]');
        var restartButton = root.querySelector('[data-nf-restart]');

        if (!toggle || !label || !panel || !figure || !ring || !count || steps.length === 0
            || !now || !nowName || !nowText || !done || !restartButton) {
            return;
        }

        var seconds = parseInt(root.getAttribute('data-stretch-seconds'), 10);
        var durationMs = (isFinite(seconds) && seconds > 0 ? seconds : 20) * 1000;
        var stepMs = durationMs / steps.length;
        var openLabel = label.textContent;
        var timer = 0;
        var startedAt = 0;
        var currentStep = -1;

        figure.style.setProperty('--nf-step-ms', Math.round(stepMs) + 'ms');

        function announce(message) {
            if (live) {
                live.textContent = message;
            }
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
                var name = steps[index].textContent.trim();
                var text = steps[index].getAttribute('data-nf-step-text');

                nowName.textContent = name;
                nowText.textContent = text;
                void figure.getBoundingClientRect();
                figure.setAttribute('data-step', steps[index].getAttribute('data-nf-step'));
                announce('Step ' + (index + 1) + ' of ' + steps.length + ', ' + name + ': ' + text);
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
            now.hidden = true;
            done.hidden = false;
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
            now.hidden = false;
            done.hidden = true;
            restartButton.hidden = true;
            startedAt = Date.now();
            draw(0);
            setStep(0);
            timer = window.setInterval(tick, TICK_MS);
        }

        function open() {
            panel.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            label.textContent = 'Close stretch';
            start();

            if (heading) {
                heading.focus();
            }
        }

        function isOpen() {
            return !panel.hidden;
        }

        function close() {
            var wasRunning = timer !== 0;

            clearTimer();
            setStep(-1);
            panel.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            label.textContent = openLabel;
            toggle.focus();

            if (wasRunning) {
                announce('Stretch stopped.');
            }
        }

        root.hidden = false;

        toggle.addEventListener('click', function () {
            if (isOpen()) {
                close();
            } else {
                open();
            }
        });

        restartButton.addEventListener('click', function () {
            start();

            if (heading) {
                heading.focus();
            }
        });

        document.addEventListener('keydown', function (event) {
            if ((event.key === 'Escape' || event.key === 'Esc') && isOpen()) {
                event.preventDefault();
                close();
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
