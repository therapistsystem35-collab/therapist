@php
    $spinnerColor = $spinnerColor ?? '#3E6AB3';
    $spinnerTrackColor = $spinnerTrackColor ?? '#eaf0f8';
@endphp
{{-- Inline critical CSS for FOUC gate — must not depend on external stylesheets. --}}
<style>
    html.tl-css-pending .fi-main,
    html.tl-css-pending .fi-main-ctn {
        visibility: hidden !important;
    }

    #tl-css-gate {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 99998;
        place-items: center;
        background: rgba(255, 255, 255, 0.92);
        pointer-events: none;
    }

    html.tl-css-pending #tl-css-gate {
        display: grid;
    }

    .tl-css-gate__spinner {
        width: 2.25rem;
        height: 2.25rem;
        border: 3px solid {{ $spinnerTrackColor }};
        border-top-color: {{ $spinnerColor }};
        border-radius: 9999px;
        animation: tl-css-gate-spin 0.7s linear infinite;
    }

    .tl-css-gate__label {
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

    @keyframes tl-css-gate-spin {
        to { transform: rotate(360deg); }
    }

    html.dark #tl-css-gate {
        background: rgba(15, 23, 42, 0.92);
    }

    html.dark .tl-css-gate__spinner {
        border-color: rgba(148, 163, 184, 0.25);
        border-top-color: {{ $spinnerColor }};
    }
</style>
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
</script>
