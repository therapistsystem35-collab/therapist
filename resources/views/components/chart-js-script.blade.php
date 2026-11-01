@props([
    'async' => false,
    'defer' => false,
    'dataAttributes' => [],
])

<script
    src="{{ asset(config('vendor-assets.chart_js')) }}"
    nonce="{{ $cspNonce }}"
    data-navigate-once
    @if ($async) async @endif
    @if ($defer) defer @endif
    @foreach ($dataAttributes as $attribute => $value)
        data-{{ $attribute }}="{{ $value }}"
    @endforeach
></script>
<script nonce="{{ $cspNonce }}">
    (function () {
        var tag = document.currentScript && document.currentScript.previousElementSibling;
        var apply = function () {
            if (window.Chart && window.Chart.defaults && window.Chart.defaults.font) {
                window.Chart.defaults.font.family = 'Manrope, "Segoe UI", system-ui, sans-serif';
            }
        };
        if (tag && tag.tagName === 'SCRIPT') {
            tag.addEventListener('load', apply);
        }
        apply();
    })();
</script>
