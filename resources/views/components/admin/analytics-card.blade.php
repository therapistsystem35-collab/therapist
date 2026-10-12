@props([
    'title',
    'description',
    'ready' => false,
    'empty' => false,
    'emptyTitle' => 'Nothing to show yet',
    'emptyText' => 'There is no data for this period.',
    'icon' => 'chart-bar',
    'tall' => false,
])

<article {{ $attributes->class(['admin-analytics__panel', 'admin-analytics__chart-card']) }}>
    <header class="admin-analytics__chart-head">
        <div>
            <h3 class="admin-analytics__chart-title">{{ $title }}</h3>
            <p class="admin-analytics__chart-desc">{{ $description }}</p>
        </div>
        @isset($controls)
            <div class="admin-analytics__controls-slot">{{ $controls }}</div>
        @endisset
    </header>

    @if (! $ready)
        <div @class(['admin-analytics__skeleton', 'admin-analytics__chart-body', 'is-tall' => $tall]) aria-busy="true" aria-label="Loading {{ $title }}"></div>
    @elseif ($empty)
        <div class="admin-analytics__blank-body">
            <x-ui.empty-state :title="$emptyTitle" :description="$emptyText" :icon="$icon" size="compact" />
        </div>
    @else
        {{ $slot }}
    @endif

    @isset($footer)
        <footer class="admin-analytics__chart-foot">{{ $footer }}</footer>
    @endisset
</article>
