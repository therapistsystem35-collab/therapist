(function () {
    'use strict';

    var root = document.getElementById('tl-public-plans');

    if (!root) {
        return;
    }

    document.documentElement.classList.add('tl-plans-interactive');

    if (!window.matchMedia || !window.requestAnimationFrame) {
        return;
    }

    var cards = Array.prototype.slice.call(root.querySelectorAll('.tl-public-plans__card'));

    if (!cards.length) {
        return;
    }

    var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
    var motionAllowed = window.matchMedia('(prefers-reduced-motion: no-preference)');
    var enabled = false;
    var pointerFrame = 0;
    var priceFrame = 0;
    var pendingCard = null;
    var pendingX = 0;
    var pendingY = 0;

    function cancelFrame(frame) {
        if (frame) {
            window.cancelAnimationFrame(frame);
        }
    }

    function renderPointerPosition() {
        pointerFrame = 0;

        if (!enabled || !pendingCard) {
            return;
        }

        pendingCard.style.setProperty('--tl-pointer-x', pendingX + 'px');
        pendingCard.style.setProperty('--tl-pointer-y', pendingY + 'px');
    }

    function onPointerEnter(event) {
        event.currentTarget.classList.add('tl-pointer-active');
    }

    function onPointerMove(event) {
        var card = event.currentTarget;
        var bounds = card.getBoundingClientRect();

        pendingCard = card;
        pendingX = event.clientX - bounds.left;
        pendingY = event.clientY - bounds.top;

        if (!pointerFrame) {
            pointerFrame = window.requestAnimationFrame(renderPointerPosition);
        }
    }

    function onPointerLeave(event) {
        var card = event.currentTarget;

        card.classList.remove('tl-pointer-active');
        card.style.removeProperty('--tl-pointer-x');
        card.style.removeProperty('--tl-pointer-y');

        if (pendingCard === card) {
            pendingCard = null;
        }
    }

    function animateUpdatedPrices() {
        priceFrame = 0;

        if (!enabled || !Element.prototype.animate) {
            return;
        }

        root.querySelectorAll('[data-pricing-root], [data-discount-root]').forEach(function (element) {
            element.getAnimations().forEach(function (animation) {
                animation.cancel();
            });

            element.animate(
                [
                    { opacity: 0.35, transform: 'translateY(3px)' },
                    { opacity: 1, transform: 'translateY(0)' },
                ],
                {
                    duration: 220,
                    easing: 'cubic-bezier(0.2, 0.75, 0.25, 1)',
                },
            );
        });
    }

    function onBillingActivation(event) {
        var button = event.target.closest('[data-billing-months]');

        if (!button || !root.contains(button)) {
            return;
        }

        cancelFrame(priceFrame);
        priceFrame = window.requestAnimationFrame(animateUpdatedPrices);
    }

    function enable() {
        if (enabled) {
            return;
        }

        enabled = true;
        cards.forEach(function (card) {
            card.addEventListener('pointerenter', onPointerEnter);
            card.addEventListener('pointermove', onPointerMove, { passive: true });
            card.addEventListener('pointerleave', onPointerLeave);
        });
        root.addEventListener('click', onBillingActivation, true);
    }

    function disable() {
        if (!enabled) {
            return;
        }

        enabled = false;
        cancelFrame(pointerFrame);
        cancelFrame(priceFrame);
        pointerFrame = 0;
        priceFrame = 0;
        pendingCard = null;

        cards.forEach(function (card) {
            card.removeEventListener('pointerenter', onPointerEnter);
            card.removeEventListener('pointermove', onPointerMove);
            card.removeEventListener('pointerleave', onPointerLeave);
            card.classList.remove('tl-pointer-active');
            card.style.removeProperty('--tl-pointer-x');
            card.style.removeProperty('--tl-pointer-y');
        });
        root.removeEventListener('click', onBillingActivation, true);
    }

    function syncInputMode() {
        if (finePointer.matches && motionAllowed.matches) {
            enable();
        } else {
            disable();
        }
    }

    function listenForChange(query) {
        if (query.addEventListener) {
            query.addEventListener('change', syncInputMode);
        } else if (query.addListener) {
            query.addListener(syncInputMode);
        }
    }

    listenForChange(finePointer);
    listenForChange(motionAllowed);
    syncInputMode();
})();
