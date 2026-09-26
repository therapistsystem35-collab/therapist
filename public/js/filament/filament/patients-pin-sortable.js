/**
 * Pinned-patients reorder (HTML5 DnD) — whole row/card is draggable.
 * Optimistic DOM move, then Livewire persist.
 * Only operates inside a container marked [data-pinned-sortable].
 */
(function () {
    var PIN_MIME = 'application/x-theralink-pin';
    var activeDragCount = 0;

    function collectEncryptedIds(container) {
        return Array.prototype.map.call(
            container.querySelectorAll('[data-pin-id]'),
            function (el) {
                return el.getAttribute('data-pin-id');
            },
        );
    }

    function disableChildLinkDragging(root) {
        root.querySelectorAll('a[href]').forEach(function (anchor) {
            anchor.setAttribute('draggable', 'false');
        });
    }

    /**
     * Browsers snapshot a huge slice of the table when dragging a <tr>.
     * Build a single-row ghost and feed it to setDragImage().
     */
    function attachSingleRowDragImage(event, row) {
        var rect = row.getBoundingClientRect();
        var ghost = document.createElement('div');
        ghost.className = 'physio-patients-drag-ghost';
        ghost.setAttribute('aria-hidden', 'true');

        if (row.tagName === 'TR') {
            var table = document.createElement('table');
            table.className = 'physio-patients-table physio-patients-drag-ghost__table';
            var tbody = document.createElement('tbody');
            tbody.className = 'physio-patients-table__body';
            var clone = row.cloneNode(true);
            clone.removeAttribute('draggable');
            clone.classList.remove('is-pin-dragging');
            disableChildLinkDragging(clone);

            var sourceCells = row.children;
            var cloneCells = clone.children;
            for (var i = 0; i < sourceCells.length; i++) {
                if (!cloneCells[i]) {
                    continue;
                }
                cloneCells[i].style.width = sourceCells[i].getBoundingClientRect().width + 'px';
                cloneCells[i].style.boxSizing = 'border-box';
            }

            tbody.appendChild(clone);
            table.appendChild(tbody);
            table.style.width = rect.width + 'px';
            ghost.appendChild(table);
        } else {
            var cardClone = row.cloneNode(true);
            cardClone.removeAttribute('draggable');
            cardClone.classList.remove('is-pin-dragging');
            cardClone.style.width = rect.width + 'px';
            disableChildLinkDragging(cardClone);
            ghost.appendChild(cardClone);
        }

        ghost.style.position = 'fixed';
        ghost.style.top = '-10000px';
        ghost.style.left = '-10000px';
        ghost.style.width = rect.width + 'px';
        ghost.style.pointerEvents = 'none';
        ghost.style.zIndex = '10000';
        document.body.appendChild(ghost);

        var offsetX = Math.max(0, Math.min(rect.width, event.clientX - rect.left));
        var offsetY = Math.max(0, Math.min(rect.height, event.clientY - rect.top));
        event.dataTransfer.setDragImage(ghost, offsetX, offsetY);

        return ghost;
    }

    function onDocumentDragOver(event) {
        if (activeDragCount < 1) {
            return;
        }

        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
    }

    function onDocumentDrop(event) {
        if (activeDragCount < 1) {
            return;
        }

        // Block browser navigation / open-as-URL when dropping outside the list.
        event.preventDefault();
        event.stopPropagation();
    }

    function ensureDocumentDropGuards() {
        if (document.documentElement.dataset.theralinkPinDropGuard === '1') {
            return;
        }

        document.documentElement.dataset.theralinkPinDropGuard = '1';
        document.addEventListener('dragover', onDocumentDragOver, true);
        document.addEventListener('drop', onDocumentDrop, true);
    }

    function bindPinnedSortable(container, onReorder) {
        if (!container || container.dataset.pinSortableBound === '1') {
            return;
        }

        container.dataset.pinSortableBound = '1';
        ensureDocumentDropGuards();
        disableChildLinkDragging(container);

        var dragEl = null;
        var dragGhost = null;
        var suppressClick = false;
        var didReorderDom = false;

        function clearDragGhost() {
            if (dragGhost && dragGhost.parentNode) {
                dragGhost.parentNode.removeChild(dragGhost);
            }
            dragGhost = null;
        }

        container.addEventListener(
            'click',
            function (event) {
                if (!suppressClick) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                suppressClick = false;
            },
            true,
        );

        container.addEventListener('dragstart', function (event) {
            var row = event.target.closest('[data-pin-id]');

            if (!row || !container.contains(row)) {
                return;
            }

            // Pin toggle / links stay interactive — do not start a drag from them.
            if (event.target.closest('.row-action, a, button')) {
                event.preventDefault();

                return;
            }

            dragEl = row;
            didReorderDom = false;
            suppressClick = false;
            activeDragCount += 1;

            event.dataTransfer.effectAllowed = 'move';
            // Avoid text/uri-list and path-like text/plain (can trigger browser navigation).
            try {
                event.dataTransfer.clearData();
            } catch (error) {
                // IE/older browsers may throw; ignore.
            }
            event.dataTransfer.setData(PIN_MIME, row.getAttribute('data-pin-id') || '');
            event.dataTransfer.setData('text/plain', 'theralink-pin-reorder');

            clearDragGhost();
            dragGhost = attachSingleRowDragImage(event, row);
            row.classList.add('is-pin-dragging');

            window.setTimeout(clearDragGhost, 50);
        });

        container.addEventListener('dragend', function () {
            if (activeDragCount > 0) {
                activeDragCount -= 1;
            }

            if (dragEl) {
                dragEl.classList.remove('is-pin-dragging');
                suppressClick = true;
            }

            var shouldPersist = didReorderDom && dragEl;
            var ids = shouldPersist ? collectEncryptedIds(container) : null;

            dragEl = null;
            didReorderDom = false;
            clearDragGhost();
            container.querySelectorAll('.is-pin-drag-over').forEach(function (el) {
                el.classList.remove('is-pin-drag-over');
            });

            // Persist on dragend (more reliable than drop when pointer releases outside).
            if (shouldPersist && typeof onReorder === 'function') {
                onReorder(ids);
            }
        });

        container.addEventListener('dragover', function (event) {
            if (!dragEl) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            event.dataTransfer.dropEffect = 'move';

            var over = event.target.closest('[data-pin-id]');
            if (!over || over === dragEl || !container.contains(over)) {
                return;
            }

            container.querySelectorAll('.is-pin-drag-over').forEach(function (el) {
                el.classList.remove('is-pin-drag-over');
            });
            over.classList.add('is-pin-drag-over');

            var rect = over.getBoundingClientRect();
            var before = event.clientY < rect.top + rect.height / 2;
            var next = before ? over : over.nextSibling;

            if (before) {
                if (dragEl.nextSibling !== over) {
                    container.insertBefore(dragEl, over);
                    didReorderDom = true;
                }
            } else if (next) {
                if (dragEl.nextSibling !== next) {
                    container.insertBefore(dragEl, next);
                    didReorderDom = true;
                }
            } else if (dragEl.parentNode === container) {
                container.appendChild(dragEl);
                didReorderDom = true;
            }
        });

        container.addEventListener('drop', function (event) {
            event.preventDefault();
            event.stopPropagation();
            // Persistence happens in dragend.
        });
    }

    window.theralinkBindPinnedPatientSortable = bindPinnedSortable;
})();
