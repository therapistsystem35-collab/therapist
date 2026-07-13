@props([
    'resource',
])

@php
    /** @var array{url: string, integrity: string, crossorigin: string} $asset */
    $asset = config("cdn-resources.{$resource}");

    if (! is_array($asset) || ! isset($asset['url'], $asset['integrity'], $asset['crossorigin'])) {
        throw new InvalidArgumentException("Unknown or misconfigured CDN resource [{$resource}].");
    }
@endphp

<link
    rel="stylesheet"
    href="{{ $asset['url'] }}"
    integrity="{{ $asset['integrity'] }}"
    crossorigin="{{ $asset['crossorigin'] }}"
>
