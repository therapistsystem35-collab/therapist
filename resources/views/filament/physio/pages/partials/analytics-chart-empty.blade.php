@props([
    'height' => 220,
    'icon' => 'chart-bar',
])

<div class="analytics-chart-empty-wrap" style="height: {{ (int) $height }}px;">
    <x-ui.empty-state
        title="No data for this period"
        description="Try selecting a wider date range"
        size="compact"
    >
        <x-slot:icon>
            <x-ui.icon :name="$icon" class="tl-empty-state__icon" aria-hidden="true" />
        </x-slot:icon>
    </x-ui.empty-state>
</div>
