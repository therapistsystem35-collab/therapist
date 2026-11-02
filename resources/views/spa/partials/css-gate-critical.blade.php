@php
    $logoPath = public_path('Images/Logo-dashboards.svg');
    $logoUrl = asset('Images/Logo-dashboards.svg').(is_file($logoPath) ? '?v='.filemtime($logoPath) : '');
@endphp
{{-- FOUC gate: hide unstyled root; inline page-loader CSS so the brand mark paints before sheets load. --}}
<link rel="preload" as="image" href="{{ $logoUrl }}" type="image/svg+xml">
<style>
    html.tl-css-pending #root {
        visibility: hidden !important;
    }

/* TheraLink page loader + brand mark — single source for FOUC gate, nav, login */

.tl-brand-mark {
    --tl-brand-mark-width: 9rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    vertical-align: middle;
    line-height: 0;
}

.tl-brand-mark--sm { --tl-brand-mark-width: 5.5rem; }
.tl-brand-mark--md { --tl-brand-mark-width: 9rem; }
.tl-brand-mark--lg { --tl-brand-mark-width: 13rem; }

.tl-brand-mark__frame {
    position: relative;
    width: var(--tl-brand-mark-width);
    aspect-ratio: 1400 / 371;
    overflow: hidden;
}

/* Faded base uses the same cached asset via CSS var — one <img> decode for the wipe. */
.tl-brand-mark__frame::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image: var(--tl-brand-mark-src);
    background-repeat: no-repeat;
    background-position: center;
    background-size: contain;
    opacity: 0.14;
    pointer-events: none;
}

.tl-brand-mark__img {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: none;
    object-fit: contain;
    object-position: center;
    pointer-events: none;
    user-select: none;
}

.tl-brand-mark__img--reveal {
    opacity: 1;
    clip-path: inset(0 100% 0 0);
    animation: tl-brand-mark-wipe 2.1s ease-in-out infinite;
}

@keyframes tl-brand-mark-wipe {
    0%, 8% { clip-path: inset(0 100% 0 0); }
    48%, 62% { clip-path: inset(0 0 0 0); }
    92%, 100% { clip-path: inset(0 0 0 100%); }
}

.tl-page-loader {
    --tl-page-loader-bg: #ffffff;
    --tl-page-loader-top: 0px;
    --tl-page-loader-left: 0px;
    --tl-page-loader-width: 100%;
    --tl-page-loader-height: 100%;
    position: fixed;
    inset: 0;
    z-index: 100000;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0;
    padding: 1.5rem;
    box-sizing: border-box;
    background: var(--tl-page-loader-bg);
    color: var(--tl-loading-primary, #3e6ab3);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity 0.18s ease, visibility 0.18s ease;
}

/*
  Panel SPA: pin to *.laralcn-shell__body only (sidebar + header stay put).
  Geometry comes from JS (--tl-page-loader-*). Login / no shell = full viewport.
*/
.tl-page-loader.tl-page-loader--content {
    inset: auto;
    top: var(--tl-page-loader-top);
    left: var(--tl-page-loader-left);
    width: var(--tl-page-loader-width);
    height: var(--tl-page-loader-height);
    z-index: 40;
}

html.tl-css-pending .tl-page-loader#tl-css-gate,
.tl-page-loader.is-active {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.tl-page-loader.is-leaving {
    opacity: 0 !important;
    visibility: hidden !important;
    pointer-events: none !important;
}

.tl-page-loader__inner {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1rem;
}

.tl-page-loader__label {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

html[data-theme='dark'] .tl-page-loader,
html.dark .tl-page-loader {
    --tl-page-loader-bg: #0b1120;
}

@media (prefers-reduced-motion: reduce) {
    .tl-page-loader {
        transition: none;
    }

    .tl-brand-mark__img--reveal {
        animation: none;
        clip-path: inset(0 0 0 0);
    }

    .tl-brand-mark__frame::before {
        opacity: 0;
    }
}

</style>
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
    window.setTimeout(function () {
        if (! document.documentElement.classList.contains('tl-css-pending')) {
            return;
        }

        document.documentElement.classList.remove('tl-css-pending');

        var gate = document.getElementById('tl-css-gate');
        if (gate) {
            gate.classList.remove('is-active', 'is-leaving');
            gate.setAttribute('aria-busy', 'false');
        }
    }, 4000);
</script>
