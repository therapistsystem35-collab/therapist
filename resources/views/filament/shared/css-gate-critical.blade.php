@php
    $spinnerColor = $spinnerColor ?? '#3E6AB3';
    $spinnerTrackColor = $spinnerTrackColor ?? '#eaf0f8';
@endphp
{{-- Inline critical CSS for FOUC gate — keeps unstyled main content hidden without a full-screen white curtain. --}}
<style>
    html.tl-css-pending .fi-main,
    html.tl-css-pending .fi-main-ctn {
        visibility: hidden !important;
    }

    #tl-css-gate {
        display: none !important;
    }
</style>
<script nonce="{{ $cspNonce ?? '' }}" data-navigate-once>
    document.documentElement.classList.add('tl-css-pending');
</script>
