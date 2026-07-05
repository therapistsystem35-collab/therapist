@props([
    'height' => 220,
    'icon' => 'chart-bar',
])

<div
    class="analytics-chart-empty"
    style="height: {{ (int) $height }}px;"
>
    <x-ui.icon :name="$icon" class="analytics-chart-empty__icon" aria-hidden="true" />
    <p class="analytics-chart-empty__text">No data for this period</p>
    <p class="analytics-chart-empty__hint">Try selecting a wider date range</p>
</div>
