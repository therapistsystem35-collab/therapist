/**
 * Google Forms–style question reorder.
 * Pointer drag from the handle: a floating card follows the cursor,
 * a same-size placeholder marks the insert slot, and sibling cards
 * FLIP-animate out of the way as the slot moves.
 */
(function () {
    var DRAG_THRESHOLD_PX = 4;
    var SHIFT_MS = 180;

    function isShownFieldCard(el) {
        return !!(
            el.matches
            && el.matches('[data-field-key]')
            && el.style.display !== 'none'
            && !el.classList.contains('is-tpl-dragging-origin')
        );
    }

    function fieldCards(container) {
        return Array.prototype.filter.call(container.children, isShownFieldCard);
    }

    function collectFieldKeys(container, draggedKey) {
        var keys = [];

        Array.prototype.forEach.call(container.children, function (el) {
            if (el.classList && el.classList.contains('tpl-forms-q-placeholder')) {
                if (draggedKey) {
                    keys.push(draggedKey);
                }

                return;
            }

            if (!isShownFieldCard(el)) {
                return;
            }

            var key = el.getAttribute && el.getAttribute('data-field-key');

            if (key && key !== draggedKey) {
                keys.push(key);
            }
        });

        return keys;
    }

    function disableChildLinkDragging(root) {
        root.querySelectorAll('a[href]').forEach(function (anchor) {
            anchor.setAttribute('draggable', 'false');
        });
    }

    function animateListShift(container, floatingEl, mutate) {
        var tracked = Array.prototype.filter.call(container.children, function (el) {
            return el !== floatingEl;
        });
        var first = new Map();

        tracked.forEach(function (el) {
            first.set(el, el.getBoundingClientRect());
        });

        mutate();

        Array.prototype.forEach.call(container.children, function (el) {
            if (el === floatingEl) {
                return;
            }

            var prev = first.get(el);

            if (!prev) {
                return;
            }

            var next = el.getBoundingClientRect();
            var dy = prev.top - next.top;

            if (Math.abs(dy) < 1) {
                return;
            }

            el.style.transition = 'none';
            el.style.transform = 'translateY(' + dy + 'px)';
            // Force layout so the invert is applied before we play.
            void el.offsetWidth;
            el.style.transition = 'transform ' + SHIFT_MS + 'ms ease';
            el.style.transform = '';
        });
    }

    function bindTemplateQuestionsSortable(container, onReorder) {
        if (!container || container.dataset.tplSortableBound === '1') {
            return;
        }

        container.dataset.tplSortableBound = '1';
        disableChildLinkDragging(container);

        var pointerId = null;
        var startX = 0;
        var startY = 0;
        var offsetX = 0;
        var offsetY = 0;
        var card = null;
        var floater = null;
        var placeholder = null;
        var dragging = false;
        var didReorder = false;
        var originNext = null;

        function resetTransforms() {
            Array.prototype.forEach.call(container.children, function (el) {
                el.style.transition = '';
                el.style.transform = '';
            });
        }

        function positionFloater(clientX, clientY) {
            if (!floater) {
                return;
            }

            floater.style.left = clientX - offsetX + 'px';
            floater.style.top = clientY - offsetY + 'px';
        }

        function slotFromPoint(clientY) {
            var cards = fieldCards(container);
            var i;

            for (i = 0; i < cards.length; i++) {
                var rect = cards[i].getBoundingClientRect();
                var mid = rect.top + rect.height / 2;

                if (clientY < mid) {
                    return cards[i];
                }
            }

            return null;
        }

        function movePlaceholderTo(clientY) {
            if (!placeholder || !placeholder.parentNode) {
                return;
            }

            var before = slotFromPoint(clientY);
            var target = before || null;

            if (target === placeholder.nextElementSibling) {
                return;
            }

            if (!target && placeholder.parentNode === container && placeholder === container.lastElementChild) {
                return;
            }

            animateListShift(container, card, function () {
                if (target) {
                    if (placeholder.nextElementSibling !== target) {
                        container.insertBefore(placeholder, target);
                        didReorder = true;
                    }
                } else if (placeholder !== container.lastElementChild) {
                    container.appendChild(placeholder);
                    didReorder = true;
                }
            });
        }

        function startDrag(event) {
            dragging = true;
            didReorder = false;
            container.classList.add('is-sorting');
            document.documentElement.classList.add('tpl-forms-is-sorting');

            var rect = card.getBoundingClientRect();
            offsetX = event.clientX - rect.left;
            offsetY = event.clientY - rect.top;

            placeholder = document.createElement('div');
            placeholder.className = 'tpl-forms-q-placeholder';
            placeholder.setAttribute('aria-hidden', 'true');
            placeholder.style.height = rect.height + 'px';
            placeholder.style.width = rect.width + 'px';

            originNext = card.nextElementSibling;
            container.insertBefore(placeholder, card);
            card.classList.add('is-tpl-dragging-origin');

            floater = card.cloneNode(true);
            floater.classList.remove('is-tpl-dragging-origin');
            floater.classList.add('is-tpl-float');
            floater.setAttribute('data-field-key', '');
            floater.querySelectorAll('[id]').forEach(function (el) {
                el.removeAttribute('id');
            });
            floater.style.width = rect.width + 'px';
            floater.style.left = rect.left + 'px';
            floater.style.top = rect.top + 'px';
            document.body.appendChild(floater);

            positionFloater(event.clientX, event.clientY);
        }

        function finishDrag() {
            if (!card || !dragging) {
                cleanupPointer();

                return;
            }

            var draggedKey = card.getAttribute('data-field-key');
            var keys = null;

            if (placeholder && placeholder.parentNode === container) {
                keys = collectFieldKeys(container, draggedKey);
                placeholder.parentNode.removeChild(placeholder);
            }

            if (floater && floater.parentNode) {
                floater.parentNode.removeChild(floater);
            }
            floater = null;

            card.classList.remove('is-tpl-dragging-origin');
            resetTransforms();

            var shouldPersist = dragging && didReorder && keys && keys.length > 0;

            cleanupPointer();

            if (shouldPersist && typeof onReorder === 'function') {
                onReorder(keys, draggedKey);
            }
        }

        function cleanupPointer() {
            if (pointerId !== null && card) {
                try {
                    card.releasePointerCapture(pointerId);
                } catch (error) {
                    // Capture may already be released.
                }
            }

            pointerId = null;
            card = null;
            if (floater && floater.parentNode) {
                floater.parentNode.removeChild(floater);
            }
            floater = null;
            placeholder = null;
            originNext = null;
            dragging = false;
            didReorder = false;
            container.classList.remove('is-sorting');
            document.documentElement.classList.remove('tpl-forms-is-sorting');
        }

        function onPointerMove(event) {
            if (pointerId === null || event.pointerId !== pointerId || !card) {
                return;
            }

            if (!dragging) {
                var dx = event.clientX - startX;
                var dy = event.clientY - startY;

                if ((dx * dx) + (dy * dy) < DRAG_THRESHOLD_PX * DRAG_THRESHOLD_PX) {
                    return;
                }

                startDrag(event);
            }

            event.preventDefault();
            positionFloater(event.clientX, event.clientY);
            movePlaceholderTo(event.clientY);
        }

        function onPointerUp(event) {
            if (pointerId === null || event.pointerId !== pointerId) {
                return;
            }

            finishDrag();
        }

        container.addEventListener('pointerdown', function (event) {
            if (event.button !== 0) {
                return;
            }

            var handle = event.target.closest('.tpl-forms-q__handle');
            var nextCard = event.target.closest('[data-field-key]');

            if (!handle || !nextCard || !container.contains(nextCard)) {
                return;
            }

            if (container.closest('.template-builder-page--patient-view')) {
                return;
            }

            if (event.target.closest('input, textarea, select, button, a')) {
                return;
            }

            pointerId = event.pointerId;
            card = nextCard;
            startX = event.clientX;
            startY = event.clientY;

            try {
                handle.setPointerCapture(pointerId);
            } catch (error) {
                // Pointer capture is optional.
            }

            event.preventDefault();
        });

        document.addEventListener('pointermove', function (event) {
            if (pointerId === null || event.pointerId !== pointerId) {
                return;
            }

            onPointerMove(event);
        });

        document.addEventListener('pointerup', function (event) {
            if (pointerId === null || event.pointerId !== pointerId) {
                return;
            }

            onPointerUp(event);
        });

        document.addEventListener('pointercancel', function (event) {
            if (pointerId === null || event.pointerId !== pointerId) {
                return;
            }

            onPointerUp(event);
        });
    }

    window.theralinkBindTemplateQuestionsSortable = bindTemplateQuestionsSortable;
})();
