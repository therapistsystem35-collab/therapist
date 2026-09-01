@props([
    'count' => 4,
])

<div
    {{ $attributes->class(['tl-stat-skeleton-grid']) }}
    role="status"
    aria-live="polite"
>
    @for ($i = 0; $i < (int) $count; $i++)
        <x-loading.stat-card-skeleton />
    @endfor
    <span class="sr-only">Loading summary…</span>
</div>
