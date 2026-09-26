@props([
    'items' => [],
    'truncate' => false,
])

@php
    $listClass = 'tl-breadcrumb__list';

    if ($truncate) {
        $listClass .= ' tl-breadcrumb__list--truncate';
    }
@endphp

<nav {{ $attributes->merge(['class' => 'tl-breadcrumb']) }} aria-label="Breadcrumb">
    <ol class="{{ $listClass }}">
        @foreach ($items as $item)
            @php
                $label = is_array($item) ? (string) ($item['label'] ?? '') : '';
                $url = is_array($item) ? ($item['url'] ?? null) : null;
                $isCurrent = blank($url);
            @endphp
            <li class="tl-breadcrumb__item">
                @if ($isCurrent)
                    <span class="tl-breadcrumb__current" aria-current="page" title="{{ $label }}">{{ $label }}</span>
                @else
                    <a class="tl-breadcrumb__link" href="{{ $url }}" wire:navigate>{{ $label }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
