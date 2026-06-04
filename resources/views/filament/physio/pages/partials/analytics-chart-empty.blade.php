@props([
    'height' => 220,
    'icon' => 'ti-chart-bar-off',
])

<div
    style="height: {{ (int) $height }}px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px;"
>
    <i class="ti {{ $icon }}" style="font-size: 28px; color: #d1d5db;" aria-hidden="true"></i>
    <p style="font-size: 13px; color: #9ca3af; margin: 0;">No data for this period</p>
    <p style="font-size: 12px; color: #d1d5db; margin: 0;">Try selecting a wider date range</p>
</div>
