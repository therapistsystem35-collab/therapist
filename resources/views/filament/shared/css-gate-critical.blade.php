@php
    $spinnerColor = $spinnerColor ?? '#3E6AB3';
    $spinnerTrackColor = $spinnerTrackColor ?? '#eaf0f8';
    $iconPath = public_path('Images/icon.svg');
    $iconUrl = asset('Images/icon.svg').(is_file($iconPath) ? '?v='.filemtime($iconPath) : '');
@endphp
{{-- Inline critical CSS for FOUC gate — brand page loader until styles + first paint are ready. --}}
<link rel="preload" as="image" href="{{ $iconUrl }}" type="image/svg+xml">
<style>
    html.tl-css-pending .fi-main,
    html.tl-css-pending .fi-main-ctn {
        visibility: hidden !important;
    }

    #tl-css-gate.tl-page-loader {
        --tl-page-loader-bg: #ffffff;
        --tl-page-loader-fg: {{ $spinnerColor }};
        --tl-brand-mark-width: 7.25rem;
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
        color: var(--tl-page-loader-fg);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.28s ease, visibility 0.28s ease;
    }

    html.tl-css-pending #tl-css-gate.tl-page-loader,
    #tl-css-gate.tl-page-loader.is-active {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    #tl-css-gate.tl-page-loader.is-leaving {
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

    .tl-brand-mark {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        line-height: 0;
    }

    .tl-brand-mark__frame {
        position: relative;
        width: var(--tl-brand-mark-width, 7.25rem);
        aspect-ratio: 1808 / 1348;
        overflow: hidden;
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

    .tl-brand-mark__img--base {
        opacity: 0.14;
    }

    .tl-brand-mark__img--reveal {
        opacity: 1;
        clip-path: inset(0 100% 0 0);
        animation: tl-brand-mark-wipe 2.1s ease-in-out infinite;
    }

    @keyframes tl-brand-mark-wipe {
        0%,
        8% {
            clip-path: inset(0 100% 0 0);
        }

        48%,
        62% {
            clip-path: inset(0 0 0 0);
        }

        92%,
        100% {
            clip-path: inset(0 0 0 100%);
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #tl-css-gate.tl-page-loader {
            transition: none;
        }

        .tl-brand-mark__img--reveal {
            animation: none;
            clip-path: inset(0 0 0 0);
        }

        .tl-brand-mark__img--base {
            opacity: 0;
        }
    }

    html[data-theme='dark'] #tl-css-gate.tl-page-loader,
    html.dark #tl-css-gate.tl-page-loader {
        --tl-page-loader-bg: #0b1120;
    }
</style>
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
</script>
