@props([
    'resource',
    'async' => false,
    'defer' => false,
    'dataAttributes' => [],
])

@php
    /** @var array{url: string, integrity: string, crossorigin: string} $asset */
    $asset = config("cdn-resources.{$resource}");

    if (! is_array($asset) || ! isset($asset['url'], $asset['integrity'], $asset['crossorigin'])) {
        throw new InvalidArgumentException("Unknown or misconfigured CDN resource [{$resource}].");
    }
@endphp

<script
    src="{{ $asset['url'] }}"
    integrity="{{ $asset['integrity'] }}"
    crossorigin="{{ $asset['crossorigin'] }}"
    @if ($async) async @endif
    @if ($defer) defer @endif
    @foreach ($dataAttributes as $attribute => $value)
        data-{{ $attribute }}="{{ $value }}"
    @endforeach
></script>
