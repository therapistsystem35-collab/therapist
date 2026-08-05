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
