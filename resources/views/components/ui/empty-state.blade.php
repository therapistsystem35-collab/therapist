@props([
    'title',
    'description' => null,
    'size' => 'default',
])

@php
    /** @var string|null $iconName Heroicon short name from attribute (e.g. inbox → heroicon-o-inbox) */
    $iconName = $attributes->get('icon');
    $attributes = $attributes->except('icon');
    $sizeClass = $size === 'compact' ? 'tl-empty-state--compact' : 'tl-empty-state--default';
    $heroicon = filled($iconName) && is_string($iconName) ? 'heroicon-o-'.$iconName : null;
    $hasIconSlot = isset($icon) && $icon instanceof \Illuminate\View\ComponentSlot && ! $icon->isEmpty();
@endphp

<div
    role="status"
    {{ $attributes->class(['tl-empty-state', $sizeClass]) }}
>
    @if ($hasIconSlot)
        <div class="tl-empty-state__icon-wrap" aria-hidden="true">
            {{ $icon }}
        </div>
    @elseif ($heroicon)
        <div class="tl-empty-state__icon-wrap" aria-hidden="true">
            <x-dynamic-component :component="$heroicon" class="tl-empty-state__icon" />
        </div>
    @endif

    <h3 class="tl-empty-state__title">{{ $title }}</h3>

    @if (filled($description))
        <p class="tl-empty-state__description">{{ $description }}</p>
    @endif

    @isset($actions)
        <div class="tl-empty-state__actions">
            {{ $actions }}
        </div>
    @endisset
</div>
